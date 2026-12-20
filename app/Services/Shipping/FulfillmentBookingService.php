<?php

namespace App\Services\Shipping;

use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\User;
use App\Support\IndonesianPhoneNumber;
use App\Support\Shipping\FulfillmentProviderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Merchant-facing orchestration for aggregator fulfillment (stage 4b).
 *
 * One merchant action ("Pesan pickup") books the courier order and then
 * schedules pickup, because Komerce only issues the AWB in the pickup
 * response. Booking and pickup are separate steps internally: if pickup
 * fails, the booked shipment (with its provider_order_no) is kept and the
 * merchant can retry pickup without booking — or paying — twice.
 *
 * The order itself stays `processing` until the merchant marks it shipped
 * through the existing flow; booking/pickup only mirrors the AWB onto the
 * order columns so the customer tracking page can show it.
 */
class FulfillmentBookingService
{
    public function __construct(
        private readonly FulfillmentProviderManager $providers,
        private readonly KomerceCourierMap $courierMap,
        private readonly CourierTracking $courierTracking,
    ) {}

    /**
     * Whether automatic booking can be offered for this order, and if not,
     * the merchant-readable reason. Used by the order page panel; the
     * booking action re-checks everything server-side.
     *
     * @return array{supported: bool, configured: bool, pickup_complete: bool, can_book: bool, reason: string|null}
     */
    public function eligibility(Store $store, Order $order): array
    {
        $supported = $this->courierMap->supportsFulfillment((string) $order->shipping_courier);
        $configured = filled(config('shipping.fulfillment.providers.komerce.api_key'));
        $pickupComplete = $store->hasPickupSettings()
            && (int) data_get($store->settings ?? [], 'shipping.origin_destination_id', 0) > 0;

        $reason = match (true) {
            $order->payment_status !== 'paid' || $order->status !== 'processing' => 'Automatic booking is available once the order is paid and processing.',
            ! $supported => 'This courier cannot be booked through Komerce yet. Record the shipment manually instead.',
            ! $configured => 'Automatic courier booking is not configured on the platform yet. Record the shipment manually instead.',
            ! $pickupComplete => 'Complete the store pickup address (name, phone, address, and shipping origin) in store settings before booking a pickup.',
            (int) $order->shipping_destination_id < 1 => 'This order has no verified shipping destination, so it cannot be booked automatically. Record the shipment manually instead.',
            IndonesianPhoneNumber::normalize($order->customer_phone) === null => 'The customer phone number is not in a format the courier accepts (starting with 0 or 62). Record the shipment manually instead.',
            default => null,
        };

        return [
            'supported' => $supported,
            'configured' => $configured,
            'pickup_complete' => $pickupComplete,
            'can_book' => $reason === null,
            'reason' => $reason,
        ];
    }

    /**
     * Book (idempotently) and schedule pickup for an order.
     *
     * @throws FulfillmentUnavailableException
     */
    public function bookPickup(Store $store, Order $order, User $actor, Carbon $pickupAt, string $vehicle): Shipment
    {
        $this->validatePickupWindow($order, $pickupAt, $vehicle);

        $eligibility = $this->eligibility($store, $order);
        if (! $eligibility['can_book']) {
            throw new FulfillmentUnavailableException((string) $eligibility['reason']);
        }

        // Serialize double clicks / retries for the same order so two
        // courier orders can never be created for it.
        return Cache::lock('fulfillment-book-'.$order->id, 60)->block(15, function () use ($store, $order, $actor, $pickupAt, $vehicle): Shipment {
            $shipment = $this->book($store, $order, $actor);

            if ($shipment->pickup_scheduled_at !== null && filled($shipment->tracking_number)) {
                return $shipment;
            }

            $result = $this->providers->default()->requestPickup($shipment, $pickupAt, $vehicle);

            return DB::transaction(function () use ($order, $shipment, $result): Shipment {
                $shipment->update([
                    'status' => Shipment::STATUS_PICKUP_SCHEDULED,
                    'provider_status' => $result['provider_status'],
                    'pickup_scheduled_at' => $result['pickup_scheduled_at'],
                    'tracking_number' => $result['tracking_number'] ?? $shipment->tracking_number,
                    'tracking_url' => $this->courierTracking->trackingUrl($shipment->courier),
                ]);

                if (filled($shipment->tracking_number)) {
                    $order->update([
                        'shipping_tracking_number' => $shipment->tracking_number,
                        'shipping_tracking_url' => $shipment->tracking_url,
                    ]);
                }

                $this->recordEvent($shipment, 'pickup_scheduled', 'Courier pickup scheduled', $result['raw']);

                return $shipment->refresh();
            });
        });
    }

    /**
     * Cancel a booked shipment before it is shipped. The order returns to
     * (stays in) processing and the manual flow is available again.
     *
     * @throws FulfillmentUnavailableException
     */
    public function cancel(Store $store, Order $order): Shipment
    {
        $shipment = $this->providerShipment($store, $order);

        if ($shipment->cancelled_at !== null) {
            return $shipment;
        }

        if (in_array($order->status, ['shipped', 'delivered'], true)) {
            throw new FulfillmentUnavailableException(
                'This order has already been shipped, so the courier booking can no longer be cancelled.'
            );
        }

        $result = $this->providers->default()->cancelShipment($shipment);

        return DB::transaction(function () use ($order, $shipment, $result): Shipment {
            $shipment->update([
                'status' => Shipment::STATUS_CANCELLED,
                'provider_status' => $result['provider_status'],
                'cancelled_at' => now(),
            ]);

            $order->update([
                'status' => 'processing',
                'shipping_tracking_number' => null,
                'shipping_tracking_url' => null,
            ]);

            $this->recordEvent($shipment, 'cancelled', 'Courier booking cancelled', $result['raw']);

            return $shipment->refresh();
        });
    }

    /**
     * Generate (once) and return the stored label path or external URL.
     *
     * @throws FulfillmentUnavailableException
     */
    public function label(Store $store, Order $order): Shipment
    {
        $shipment = $this->providerShipment($store, $order);

        if (filled($shipment->label_url)) {
            return $shipment;
        }

        if ($shipment->pickup_scheduled_at === null) {
            throw new FulfillmentUnavailableException(
                'Schedule the courier pickup first; Komerce only generates the label after pickup is scheduled.'
            );
        }

        $result = $this->providers->default()->printLabel($shipment);

        $shipment->update(['label_url' => $result['label_url']]);
        $this->recordEvent($shipment, 'label_generated', 'Shipping label generated', $result['raw']);

        return $shipment->refresh();
    }

    /**
     * Pull the AWB history into shipment_events (deduplicated). Automatic
     * webhook/polling sync arrives in stage 4c; this is the manual refresh.
     *
     * @throws FulfillmentUnavailableException
     */
    public function syncTracking(Store $store, Order $order): int
    {
        $shipment = $this->providerShipment($store, $order);

        if (blank($shipment->tracking_number)) {
            throw new FulfillmentUnavailableException(
                'No airway bill has been issued for this booking yet, so there is no tracking history to fetch.'
            );
        }

        $events = $this->providers->default()->trackShipment($shipment);
        $created = 0;

        foreach ($events as $event) {
            $occurredAt = $event['occurred_at'] ?? now();
            $exists = $shipment->events()
                ->where('status', $event['status'])
                ->where('occurred_at', $occurredAt)
                ->where('description', $event['description'])
                ->exists();

            if (! $exists) {
                $shipment->events()->create([
                    'store_id' => $shipment->store_id,
                    'order_id' => $shipment->order_id,
                    'status' => mb_substr($event['status'], 0, 60),
                    'description' => $event['description'] !== null
                        ? mb_substr($event['description'], 0, 500)
                        : null,
                    'payload' => $event['raw'],
                    'occurred_at' => $occurredAt,
                ]);
                $created++;
            }
        }

        $lastStatus = collect($events)->last()['raw']['last_status'] ?? null;
        if (filled($lastStatus)) {
            $shipment->update(['provider_status' => mb_substr((string) $lastStatus, 0, 60)]);
        }

        return $created;
    }

    /**
     * The active (or latest) provider shipment for an order, tenant-scoped.
     *
     * @throws FulfillmentUnavailableException
     */
    public function providerShipment(Store $store, Order $order): Shipment
    {
        $shipment = Shipment::query()
            ->where('store_id', $store->id)
            ->where('order_id', $order->id)
            ->whereNotNull('provider_order_no')
            ->latest('id')
            ->first();

        if ($shipment === null) {
            throw new FulfillmentUnavailableException(
                'This order has no courier booking yet. Book a pickup first or record the shipment manually.'
            );
        }

        return $shipment;
    }

    public function labelFileExists(Shipment $shipment): bool
    {
        return filled($shipment->label_url)
            && ! str_starts_with((string) $shipment->label_url, 'http')
            && Storage::disk('local')->exists((string) $shipment->label_url);
    }

    private function book(Store $store, Order $order, User $actor): Shipment
    {
        $existing = Shipment::query()
            ->where('store_id', $store->id)
            ->where('order_id', $order->id)
            ->whereNotNull('provider_order_no')
            ->whereNull('cancelled_at')
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $manual = Shipment::query()
            ->where('store_id', $store->id)
            ->where('order_id', $order->id)
            ->whereNull('cancelled_at')
            ->latest('id')
            ->first();

        if ($manual !== null) {
            throw new FulfillmentUnavailableException(
                'This order already has a manually recorded shipment, so it cannot also be booked automatically.'
            );
        }

        $shipment = new Shipment([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'provider' => KomerceFulfillmentProvider::PROVIDER,
            'courier' => (string) $order->shipping_courier,
            'service' => $order->shipping_service,
            'tracking_number' => null,
            'status' => Shipment::STATUS_BOOKED,
        ]);
        $shipment->save();

        try {
            $result = $this->providers->default()->bookShipment(
                $shipment,
                $this->bookingPayload($store, $order, $actor),
            );
        } catch (\Throwable $exception) {
            // Nothing was booked at the provider; do not leave a phantom
            // shipment behind. The manual flow stays available.
            $shipment->delete();
            throw $exception;
        }

        $shipment->update([
            'provider_order_no' => $result['provider_order_no'],
            'provider_status' => $result['provider_status'],
            'booked_at' => now(),
        ]);
        $this->recordEvent($shipment, 'booked', 'Courier order booked', $result['raw']);

        return $shipment->refresh();
    }

    /** @return array<string, mixed> */
    private function bookingPayload(Store $store, Order $order, User $actor): array
    {
        $pickup = $store->pickupSettings();
        $order->loadMissing('items.product');

        $items = $order->items->map(function ($item): array {
            $product = $item->product;
            $unitPrice = (int) round((float) $item->unit_price);

            return [
                'product_name' => $item->product_name,
                'product_variant_name' => (string) ($item->variant_name ?: '-'),
                'product_price' => $unitPrice,
                // Product weight/dimensions when recorded; the fallbacks
                // keep the required Komerce fields present for products
                // that never had dimensions captured.
                'product_weight' => (int) ($product?->weight_grams ?: 1000),
                'product_width' => (int) ($product?->width_cm ?: 10),
                'product_height' => (int) ($product?->height_cm ?: 10),
                'product_length' => (int) ($product?->length_cm ?: 10),
                'qty' => (int) $item->quantity,
                'subtotal' => $unitPrice * (int) $item->quantity,
            ];
        })->values()->all();

        return [
            'brand_name' => $store->name,
            'shipper' => [
                'name' => $pickup['name'],
                'phone' => IndonesianPhoneNumber::normalize($pickup['phone']),
                'destination_id' => (int) data_get($store->settings ?? [], 'shipping.origin_destination_id', 0),
                'address' => $pickup['address'],
                'email' => $actor->email,
            ],
            'receiver' => [
                'name' => $order->customer_name,
                'phone' => IndonesianPhoneNumber::normalize($order->customer_phone),
                'destination_id' => (int) $order->shipping_destination_id,
                'address' => trim(implode(', ', array_filter([
                    $order->shipping_address,
                    $order->shipping_city,
                    $order->shipping_province,
                    $order->shipping_postal_code,
                ]))),
                'email' => $order->customer_email,
            ],
            'courier' => $this->courierMap->providerCourier((string) $order->shipping_courier),
            'checkout_service' => (string) $order->shipping_service,
            'weight_grams' => max(1, (int) ($order->shipping_weight_grams ?: 1000)),
            'item_value' => (int) round((float) $order->subtotal),
            'notes' => (string) ($order->customer_note ?? ''),
            'items' => $items,
        ];
    }

    private function validatePickupWindow(Order $order, Carbon $pickupAt, string $vehicle): void
    {
        if (! in_array($vehicle, KomerceFulfillmentProvider::VEHICLES, true)) {
            throw new FulfillmentUnavailableException('Choose a pickup vehicle: Motor, Mobil, or Truk.');
        }

        // Komerce requires pickup at least 90 minutes from now (or from
        // order creation, whichever is later).
        if ($pickupAt->lessThan(now()->addMinutes(90))) {
            throw new FulfillmentUnavailableException(
                'Pickup must be scheduled at least 90 minutes from now. Choose a later time.'
            );
        }

        $weightGrams = (int) ($order->shipping_weight_grams ?: 1000);
        if ($vehicle === 'Motor' && $weightGrams > 5000) {
            throw new FulfillmentUnavailableException(
                'Motorcycle pickup is limited to 5 kg per order. Choose Mobil or Truk for this parcel.'
            );
        }

        if ($weightGrams >= 10000 && $vehicle !== 'Truk') {
            throw new FulfillmentUnavailableException(
                'Shipments of 10 kg or more require truck pickup. Choose Truk for this parcel.'
            );
        }
    }

    /** @param array<string, mixed> $raw */
    private function recordEvent(Shipment $shipment, string $status, string $description, array $raw): void
    {
        $shipment->events()->create([
            'store_id' => $shipment->store_id,
            'order_id' => $shipment->order_id,
            'status' => $status,
            'description' => $description,
            'payload' => $raw,
            'occurred_at' => now(),
        ]);
    }
}
