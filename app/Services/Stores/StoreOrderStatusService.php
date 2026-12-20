<?php

namespace App\Services\Stores;

use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\User;
use App\Services\Shipping\CourierTracking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOrderStatusService
{
    public function __construct(private readonly CourierTracking $courierTracking) {}

    public function transition(
        Store $store,
        Order $order,
        User $actor,
        string $toStatus,
        ?string $note = null,
        ?string $trackingNumber = null,
        ?string $trackingUrl = null,
        ?string $courier = null,
        ?string $service = null,
    ): Order {
        return DB::transaction(function () use ($store, $order, $actor, $toStatus, $note, $trackingNumber, $trackingUrl, $courier, $service): Order {
            $lockedOrder = Order::query()
                ->where('store_id', $store->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'status' => 'Only paid orders can move into fulfillment.',
                ]);
            }

            $allowedTransitions = [
                'processing' => ['shipped'],
                'shipped' => ['delivered'],
            ];

            if (! in_array($toStatus, $allowedTransitions[$lockedOrder->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This order status transition is not allowed.',
                ]);
            }

            $shipmentCourier = $this->courierTracking->normalizeCourier(
                $courier ?: $lockedOrder->shipping_courier,
            );
            $normalizedTrackingNumber = $this->courierTracking->normalizeTrackingNumber((string) $trackingNumber);

            if ($toStatus === 'shipped') {
                if ($normalizedTrackingNumber === '') {
                    throw ValidationException::withMessages([
                        'tracking_number' => 'A tracking number is required before an order can be marked as shipped.',
                    ]);
                }

                // An AWB issued by the fulfillment provider (stage 4b) is
                // authoritative even when it does not match the manual
                // receipt-number pattern for the courier.
                $providerAwb = Shipment::query()
                    ->where('store_id', $store->id)
                    ->where('order_id', $lockedOrder->id)
                    ->whereNotNull('provider_order_no')
                    ->whereNull('cancelled_at')
                    ->latest('id')
                    ->value('tracking_number');

                if ($providerAwb !== $normalizedTrackingNumber
                    && ! $this->courierTracking->isValidTrackingNumber($shipmentCourier, $normalizedTrackingNumber)) {
                    throw ValidationException::withMessages([
                        'tracking_number' => sprintf(
                            'This does not look like a %s tracking number (%s). Check the number on the courier receipt and try again.',
                            $this->courierTracking->label($shipmentCourier),
                            $this->courierTracking->trackingNumberHint($shipmentCourier),
                        ),
                    ]);
                }
            }

            if ($toStatus === 'delivered' && trim((string) $note) === '') {
                throw ValidationException::withMessages([
                    'note' => 'A delivery confirmation note is required before an order can be marked as delivered.',
                ]);
            }

            if ($toStatus === 'delivered' && $lockedOrder->shipped_at === null) {
                throw ValidationException::withMessages([
                    'status' => 'An order must be shipped before it can be marked as delivered.',
                ]);
            }

            $fromStatus = $lockedOrder->status;
            $updates = ['status' => $toStatus];
            $now = now();

            if ($toStatus === 'shipped') {
                // A merchant-supplied tracking URL wins; otherwise link to the
                // courier's official tracking page.
                $resolvedTrackingUrl = trim((string) $trackingUrl) !== ''
                    ? trim((string) $trackingUrl)
                    : $this->courierTracking->trackingUrl($shipmentCourier);
                $shipmentService = trim((string) $service) !== ''
                    ? trim((string) $service)
                    : $lockedOrder->shipping_service;

                $shipment = Shipment::query()
                    ->where('store_id', $store->id)
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();

                $shipmentAttributes = [
                    'store_id' => $store->id,
                    'order_id' => $lockedOrder->id,
                    'courier' => $shipmentCourier,
                    'service' => $shipmentService,
                    'tracking_number' => $normalizedTrackingNumber,
                    'tracking_url' => $resolvedTrackingUrl,
                    'status' => Shipment::STATUS_SHIPPED,
                    'shipped_at' => $now,
                    'delivered_at' => null,
                    'notes' => $note,
                ];

                if ($shipment === null) {
                    Shipment::query()->create($shipmentAttributes);
                } else {
                    $shipment->update($shipmentAttributes);
                }

                // Legacy order columns are kept as a mirror of the shipment so
                // existing readers (notifications, older views) keep working.
                $updates['shipping_courier'] = $shipmentCourier;
                $updates['shipping_service'] = $shipmentService;
                $updates['shipping_tracking_number'] = $normalizedTrackingNumber;
                $updates['shipping_tracking_url'] = $resolvedTrackingUrl;
                $updates['shipped_at'] = $now;
            }

            if ($toStatus === 'delivered') {
                $shipment = Shipment::query()
                    ->where('store_id', $store->id)
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();

                if ($shipment === null && trim((string) $lockedOrder->shipping_tracking_number) !== '') {
                    // Order shipped before the shipments table existed and the
                    // backfill did not cover it; record the shipment now so the
                    // delivery is not lost.
                    $shipment = Shipment::query()->create([
                        'store_id' => $store->id,
                        'order_id' => $lockedOrder->id,
                        'courier' => $this->courierTracking->normalizeCourier($lockedOrder->shipping_courier),
                        'service' => $lockedOrder->shipping_service,
                        'tracking_number' => $lockedOrder->shipping_tracking_number,
                        'tracking_url' => $lockedOrder->shipping_tracking_url,
                        'status' => Shipment::STATUS_SHIPPED,
                        'shipped_at' => $lockedOrder->shipped_at,
                    ]);
                }

                $shipment?->update([
                    'status' => Shipment::STATUS_DELIVERED,
                    'delivered_at' => $now,
                    'notes' => $note,
                ]);

                $updates['delivered_at'] = $now;
            }

            $lockedOrder->update($updates);
            $lockedOrder->statusHistories()->create([
                'store_id' => $store->id,
                'user_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'note' => $note,
            ]);

            return $lockedOrder->refresh();
        });
    }
}
