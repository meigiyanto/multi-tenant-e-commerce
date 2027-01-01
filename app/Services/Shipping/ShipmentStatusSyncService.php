<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Notifications\OrderNotificationService;
use App\Support\Credentials\StoreCredentialResolver;
use App\Support\Shipping\FulfillmentProviderManager;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies provider shipment statuses to shipments/orders (stage 4c).
 *
 * Both automatic channels funnel through here so they can never diverge:
 * the Komerce webhook (push) and the shipments:reconcile-status polling
 * command (pull, for localhost/no-tunnel and as a safety net when a
 * webhook is lost). Transitions are monotonic and idempotent: a repeated
 * or out-of-order status records at most one event and never moves an
 * order backwards or re-sends a customer notification.
 */
class ShipmentStatusSyncService
{
    /** Forward-only progress ranks; cancelled/returned are handled apart. */
    private const RANK = [
        Shipment::STATUS_BOOKED => 1,
        Shipment::STATUS_PICKUP_SCHEDULED => 2,
        Shipment::STATUS_SHIPPED => 3,
        Shipment::STATUS_IN_TRANSIT => 4,
        Shipment::STATUS_OUT_FOR_DELIVERY => 5,
        Shipment::STATUS_DELIVERED => 6,
    ];

    public const TERMINAL = [
        Shipment::STATUS_DELIVERED,
        Shipment::STATUS_CANCELLED,
        Shipment::STATUS_RETURNED,
    ];

    public function __construct(
        private readonly KomerceStatusMap $statusMap,
        private readonly OrderNotificationService $notifications,
        private readonly FulfillmentProviderManager $providers,
        private readonly CourierTracking $courierTracking,
        private readonly StoreCredentialResolver $credentials,
    ) {}

    /**
     * Apply one provider status to a shipment.
     *
     * @param  array<string, mixed>  $payload  Raw provider payload, stored on the event.
     * @param  string  $dedupeKey  Stable key for this exact notification; repeats are ignored.
     * @return array{event_created: bool, order_transition: string|null, rejected: string|null}
     */
    public function applyProviderStatus(
        Shipment $shipment,
        ?string $providerStatus,
        array $payload,
        string $source,
        string $dedupeKey,
        ?CarbonInterface $occurredAt = null,
        bool $recordEvent = true,
    ): array {
        $mapped = $this->statusMap->map($providerStatus);
        $occurredAt ??= now();

        $result = DB::transaction(function () use ($shipment, $providerStatus, $payload, $source, $dedupeKey, $mapped, $occurredAt, $recordEvent): array {
            $lockedShipment = Shipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $order = Order::query()
                ->where('store_id', $lockedShipment->store_id)
                ->whereKey($lockedShipment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Proof of delivery: a simulated delivery is only accepted
            // with POD (receiver name), because the whole point of the
            // simulation is showing that `delivered` comes from the
            // courier's handover evidence, not a status flip. A second,
            // different POD never overwrites the first one.
            $podReceiver = trim((string) ($payload['pod_receiver_name'] ?? ''));
            $isSimulation = ! empty($payload['simulation'])
                || str_starts_with((string) $lockedShipment->provider_order_no, 'SIM-');
            $rejected = null;

            if ($mapped === Shipment::STATUS_DELIVERED) {
                if ($lockedShipment->status === Shipment::STATUS_DELIVERED
                    && filled($lockedShipment->pod_receiver_name)
                    && $podReceiver !== ''
                    && $podReceiver !== $lockedShipment->pod_receiver_name) {
                    $rejected = 'duplicate_pod';
                } elseif ($isSimulation && $podReceiver === ''
                    && blank($lockedShipment->pod_receiver_name)) {
                    $rejected = 'delivered_without_pod';
                }
            }

            $eventCreated = false;
            $alreadyRecorded = ! $recordEvent || $lockedShipment->events()
                ->where('payload->dedupe_key', $dedupeKey)
                ->exists();

            if (! $alreadyRecorded) {
                $lockedShipment->events()->create([
                    'store_id' => $lockedShipment->store_id,
                    'order_id' => $lockedShipment->order_id,
                    'status' => $rejected === null ? ($mapped ?? 'provider_update') : 'provider_update',
                    'description' => $rejected !== null
                        ? 'Provider status rejected ('.$rejected.'): '.($providerStatus ?? $mapped)
                        : ($mapped !== null
                            ? 'Provider status: '.($providerStatus ?? $mapped)
                            : 'Unrecognised provider status recorded without changing the order: '.($providerStatus ?? '(empty)')),
                    'payload' => array_merge($payload, [
                        'source' => $source,
                        'dedupe_key' => $dedupeKey,
                    ]),
                    'occurred_at' => $occurredAt,
                ]);
                $eventCreated = true;
            }

            if (filled($providerStatus)) {
                $lockedShipment->provider_status = mb_substr(trim((string) $providerStatus), 0, 60);
            }

            if ($rejected === null && $mapped === Shipment::STATUS_DELIVERED
                && $podReceiver !== '' && blank($lockedShipment->pod_receiver_name)) {
                $lockedShipment->pod_receiver_name = mb_substr($podReceiver, 0, 150);
                $lockedShipment->pod_received_at = filled($payload['pod_received_at'] ?? null)
                    ? $payload['pod_received_at']
                    : $occurredAt;
                $lockedShipment->pod_note = filled($payload['pod_note'] ?? null)
                    ? mb_substr((string) $payload['pod_note'], 0, 500)
                    : null;
                $lockedShipment->pod_photo_url = filled($payload['pod_photo_url'] ?? null)
                    ? mb_substr((string) $payload['pod_photo_url'], 0, 255)
                    : null;
            }

            $orderTransition = $mapped !== null && $rejected === null
                ? $this->transition($lockedShipment, $order, $mapped, $occurredAt)
                : null;

            $lockedShipment->save();

            return ['event_created' => $eventCreated, 'order_transition' => $orderTransition, 'order_id' => $order->id, 'rejected' => $rejected];
        });

        // Customer notifications share the manual flow's dedup (one
        // delivery row per order/event/channel), so a duplicate webhook
        // can never notify twice.
        if ($result['order_transition'] !== null) {
            $this->notifications->queueOrderStatusUpdated($result['order_id'], $result['order_transition']);
        }

        return [
            'event_created' => $result['event_created'],
            'order_transition' => $result['order_transition'],
            'rejected' => $result['rejected'],
        ];
    }

    /**
     * Ingest AWB-history events (deduplicated) and apply the latest
     * provider status. Shared by the merchant "Refresh tracking" action
     * and the polling reconciliation command.
     *
     * @param  list<array<string, mixed>>  $events  Driver trackShipment() shape.
     * @return int Number of new history events recorded.
     */
    public function ingestTrackingEvents(Shipment $shipment, array $events): int
    {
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
                    'status' => mb_substr((string) $event['status'], 0, 60),
                    'description' => $event['description'] !== null
                        ? mb_substr((string) $event['description'], 0, 500)
                        : null,
                    'payload' => $event['raw'],
                    'occurred_at' => $occurredAt,
                ]);
                $created++;
            }
        }

        $lastStatus = collect($events)->last()['raw']['last_status'] ?? null;
        if (filled($lastStatus)) {
            // The AWB history usually already contains an entry for the
            // latest status; only record a separate event when it does
            // not, so the customer timeline never shows it twice.
            $mapped = $this->statusMap->map((string) $lastStatus);
            $historyHasStatus = collect($events)->contains(
                fn (array $event): bool => $this->statusMap->normalize((string) $event['status'])
                    === $this->statusMap->normalize((string) $lastStatus)
                    || ($mapped !== null && $event['status'] === $mapped)
            );

            $this->applyProviderStatus(
                $shipment,
                (string) $lastStatus,
                ['last_status' => (string) $lastStatus],
                'polling',
                'polling:'.$shipment->id.':'.$this->statusMap->normalize((string) $lastStatus),
                recordEvent: ! $historyHasStatus,
            );
        }

        return $created;
    }

    /**
     * Poll the provider for every non-terminal provider shipment and
     * apply whatever status it reports. Mirrors
     * payments:reconcile-pending: safe to run on a schedule, a shipment
     * that fails to sync is logged and skipped, never fatal.
     *
     * @return int Number of shipments whose status advanced.
     */
    public function reconcileProviderShipments(): int
    {
        $advanced = 0;

        Shipment::query()
            ->whereNotNull('provider_order_no')
            ->whereNotNull('tracking_number')
            ->whereNotIn('status', self::TERMINAL)
            ->chunkById(50, function ($shipments) use (&$advanced): void {
                foreach ($shipments as $shipment) {
                    try {
                        // Stage 5: poll with the owning store's Komerce
                        // key (platform fallback only when unset). A
                        // shipment whose store has no usable key is
                        // skipped quietly, like the old global no-op.
                        $store = $shipment->store;
                        if (blank($this->credentials->komerce($store)['api_key'])) {
                            continue;
                        }

                        $before = $shipment->status;
                        $events = $this->providers->default($store)->trackShipment($shipment);
                        $this->ingestTrackingEvents($shipment, $events);

                        if ($shipment->refresh()->status !== $before) {
                            $advanced++;
                        }
                    } catch (Throwable $exception) {
                        Log::warning('Shipment status reconciliation failed for one shipment', [
                            'shipment_id' => $shipment->id,
                            'provider_order_no' => $shipment->provider_order_no,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return $advanced;
    }

    /**
     * Move shipment/order forward for a mapped status. Returns the order
     * transition ('shipped'/'delivered') when the order itself moved.
     */
    private function transition(Shipment $shipment, Order $order, string $mapped, CarbonInterface $occurredAt): ?string
    {
        if ($mapped === Shipment::STATUS_CANCELLED) {
            // A delivered parcel cannot be cancelled after the fact.
            if ($shipment->status === Shipment::STATUS_DELIVERED
                || in_array($order->status, ['shipped', 'delivered'], true)) {
                return null;
            }

            $shipment->status = Shipment::STATUS_CANCELLED;
            $shipment->cancelled_at ??= Carbon::instance($occurredAt);
            $order->update([
                'status' => 'processing',
                'shipping_tracking_number' => null,
                'shipping_tracking_url' => null,
            ]);

            return null;
        }

        if ($mapped === Shipment::STATUS_RETURNED) {
            if ($shipment->status !== Shipment::STATUS_DELIVERED) {
                $shipment->status = Shipment::STATUS_RETURNED;
            }

            return null;
        }

        $currentRank = self::RANK[$shipment->status] ?? 0;
        if (in_array($shipment->status, self::TERMINAL, true)
            || self::RANK[$mapped] <= $currentRank) {
            // Still let the order catch up below if the shipment already
            // advanced earlier (e.g. merchant marked shipped manually is
            // impossible here, but a lost earlier transition self-heals).
            if (self::RANK[$mapped] < $currentRank) {
                return null;
            }
        } else {
            $shipment->status = $mapped;
        }

        if (self::RANK[$mapped] >= self::RANK[Shipment::STATUS_SHIPPED]
            && filled($shipment->tracking_number)) {
            $shipment->shipped_at ??= Carbon::instance($occurredAt);
            $shipment->tracking_url ??= $this->courierTracking->trackingUrl($shipment->courier);
        }

        if ($mapped === Shipment::STATUS_DELIVERED) {
            $shipment->delivered_at ??= Carbon::instance($occurredAt);
        }

        $orderTransition = null;

        if (self::RANK[$mapped] >= self::RANK[Shipment::STATUS_SHIPPED]
            && $order->status === 'processing'
            && $order->payment_status === 'paid') {
            $order->update([
                'status' => 'shipped',
                'shipped_at' => $order->shipped_at ?? $occurredAt,
                'shipping_tracking_number' => $shipment->tracking_number ?? $order->shipping_tracking_number,
                'shipping_tracking_url' => $shipment->tracking_url ?? $order->shipping_tracking_url,
            ]);
            $order->statusHistories()->create([
                'store_id' => $order->store_id,
                'user_id' => null,
                'from_status' => 'processing',
                'to_status' => 'shipped',
                'note' => 'Courier status received from provider.',
            ]);
            $orderTransition = 'shipped';
        }

        if ($mapped === Shipment::STATUS_DELIVERED
            && in_array($order->status, ['processing', 'shipped'], true)
            && $order->payment_status === 'paid') {
            $fromStatus = $order->status;
            $order->update([
                'status' => 'delivered',
                'shipped_at' => $order->shipped_at ?? $occurredAt,
                'delivered_at' => $order->delivered_at ?? $occurredAt,
                // Simple complaint window: 3 days from delivery, unless
                // the customer confirms receipt first.
                'complaint_until' => $order->complaint_until
                    ?? $occurredAt->copy()->addDays(3),
                'shipping_tracking_number' => $shipment->tracking_number ?? $order->shipping_tracking_number,
                'shipping_tracking_url' => $shipment->tracking_url ?? $order->shipping_tracking_url,
            ]);
            $order->statusHistories()->create([
                'store_id' => $order->store_id,
                'user_id' => null,
                'from_status' => $fromStatus,
                'to_status' => 'delivered',
                'note' => 'Delivery confirmed by courier provider.',
            ]);
            // A jump straight to delivered notifies delivered only; the
            // shipped notification would arrive after the fact.
            $orderTransition = 'delivered';
        }

        return $orderTransition;
    }
}
