<?php

namespace App\Http\Controllers\Teams;

use App\Contracts\Shipping\ShippingProvider;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Models\ShipmentTrackingEvent;
use App\Models\Team;
use App\Services\Notifications\OrderNotificationService;
use App\Services\Orders\OrderTimelinePresenter;
use App\Services\Orders\OrderPreparationService;
use App\Services\Shipping\ShipmentBookingService;
use App\Services\Shipping\ShipmentHandoverService;
use App\Services\Shipping\ShipmentSimulationService;
use App\Services\Stores\StoreOrderStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StoreOrderController extends Controller
{
    private const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    public function index(Request $request, Team $team, Store $store): Response
    {
        $this->authorizeStore($team, $store);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $orders = Order::query()
            ->where('store_id', $store->id)
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($validated['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('order_number', 'like', '%'.$search.'%')
                        ->orWhere('customer_name', 'like', '%'.$search.'%')
                        ->orWhere('customer_email', 'like', '%'.$search.'%');
                });
            })
            ->withCount('items')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total' => (string) $order->total,
                'currency' => $order->currency,
                'items_count' => (int) $order->items_count,
                'placed_at' => $order->placed_at->toISOString(),
            ]);

        return Inertia::render('stores/orders/index', [
            'team' => ['name' => $team->name, 'slug' => $team->slug],
            'store' => ['id' => $store->id, 'name' => $store->name, 'currency' => $store->currency],
            'orders' => $orders,
            'filters' => [
                'status' => $validated['status'] ?? '',
                'search' => $validated['search'] ?? '',
            ],
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(Team $team, Store $store, Order $order, ShippingProvider $shippingProvider): Response
    {
        $this->authorizeOrder($team, $store, $order);

        $order->load([
            'items',
            'statusHistories' => fn ($query) => $query->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id'),
            'notificationDeliveries' => fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            'paymentTransactions' => fn ($query) => $query->select([
                'id', 'order_id', 'gateway', 'status', 'amount', 'currency', 'created_at', 'paid_at',
            ])->orderByDesc('created_at'),
            'refundRequests' => fn ($query) => $query->select([
                'id', 'order_id', 'status', 'reason', 'refund_reference', 'result_notes', 'return_status',
                'created_at', 'reviewed_at', 'return_received_at', 'return_inspected_at', 'return_notes', 'resolved_at',
            ])->orderByDesc('created_at'),
        ]);

        $trackingEvents = collect();
        $canFetchLiveTracking = app()->environment('production')
            && config('shipping.tracking_enabled') === true;

        if ($canFetchLiveTracking
            && $order->shipping_mode !== 'simulation'
            && in_array($order->status, ['shipped', 'delivered'], true)
            && filled($order->shipping_tracking_number)
            && filled($order->shipping_courier)
            && filled($order->customer_phone)) {
            $cacheKey = 'order-awb-tracking:'.$order->id.':'.hash('sha256', $order->shipping_tracking_number);

            try {
                $tracking = Cache::remember($cacheKey, now()->addMinutes(5), fn (): array => $shippingProvider->track(
                    (string) $order->shipping_tracking_number,
                    (string) $order->shipping_courier,
                    (string) $order->customer_phone,
                ) ?? []);
                $trackingEvents = collect(data_get($tracking, 'manifest', []))
                    ->map(fn (array $event): array => [
                        'description' => (string) ($event['manifest_description'] ?? ''),
                        'city' => (string) ($event['city_name'] ?? ''),
                        'occurred_at' => trim((string) ($event['manifest_date'] ?? '').' '.(string) ($event['manifest_time'] ?? '')),
                    ])
                    ->filter(fn (array $event): bool => $event['description'] !== '' || $event['occurred_at'] !== '')
                    ->sortBy('occurred_at')
                    ->values();
            } catch (Throwable) {
                $trackingEvents = collect();
            }
        }

        $simulationEvents = $order->shipmentTrackingEvents()->where('source', 'simulation')->get();
        $timelineEvents = $simulationEvents->map(fn (ShipmentTrackingEvent $event): array => [
            'description' => $event->description,
            'city' => $event->city,
            'occurred_at' => $event->occurred_at?->toISOString() ?? '',
            'source' => 'simulation',
            'status' => $event->status,
        ])->all();
        $timeline = app(OrderTimelinePresenter::class)->present($order, [...$trackingEvents->all(), ...$timelineEvents]);

        return Inertia::render('stores/orders/show', [
            'team' => ['name' => $team->name, 'slug' => $team->slug],
            'store' => ['id' => $store->id, 'name' => $store->name, 'currency' => $store->currency],
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'customer' => [
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'phone' => $order->customer_phone,
                ],
                'shipping' => [
                    'address' => $order->shipping_address,
                    'city' => $order->shipping_city,
                    'province' => $order->shipping_province,
                    'postal_code' => $order->shipping_postal_code,
                    'destination_label' => $order->shipping_destination_label,
                    'provider' => $order->shipping_provider,
                    'courier' => $order->shipping_courier,
                    'service' => $order->shipping_service,
                    'booking_status' => $order->shipping_booking_status,
                    'mode' => $order->shipping_mode,
                    'booking_reference' => $order->shipping_booking_reference,
                    'can_simulate_booking' => ! app()->environment('production') && $order->preparation_status === 'ready',
                    'booked_at' => $order->shipping_booked_at?->toISOString(),
                    'handover_method' => $order->shipping_handover_method,
                    'handover_recipient' => $order->shipping_handover_recipient,
                    'handover_reference' => $order->shipping_handover_reference,
                    'handover_notes' => $order->shipping_handover_notes,
                    'handed_over_at' => $order->shipping_handed_over_at?->toISOString(),
                    'can_confirm_handover' => $order->status === 'processing' && $order->payment_status === 'paid' && $order->preparation_status === 'ready',
                    'can_simulate_handover' => ! app()->environment('production'),
                    'can_advance_simulation' => ! app()->environment('production') && $order->status === 'shipped' && $order->shipping_mode === 'simulation' && $order->shipping_handover_method === 'simulation' && $simulationEvents->where('event_key', 'out_for_delivery')->isEmpty(),
                    'simulation_next_step' => app(ShipmentSimulationService::class)->nextStep($order),
                    'simulation_events' => $simulationEvents->map(fn (ShipmentTrackingEvent $event): array => ['event_key' => $event->event_key, 'description' => $event->description, 'occurred_at' => $event->occurred_at?->toISOString()])->values(),
                    'etd' => $order->shipping_etd,
                    'estimated_delivery_start_at' => $order->estimated_delivery_start_at?->toISOString(),
                    'estimated_delivery_end_at' => $order->estimated_delivery_end_at?->toISOString(),
                    'tracking_number' => $order->shipping_tracking_number,
                    'customer_tracking_url' => route('storefront.orders.track', ['orderNumber' => $order->order_number, 'token' => hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'))]),
                    'tracking_url' => $order->shipping_tracking_url,
                    'shipped_at' => $order->shipped_at?->toISOString(),
                    'delivered_at' => $order->delivered_at?->toISOString(),
                ],
                'customer_note' => $order->customer_note,
                'currency' => $order->currency,
                'subtotal' => (string) $order->subtotal,
                'shipping_amount' => (string) $order->shipping_amount,
                'discount_amount' => (string) $order->discount_amount,
                'total' => (string) $order->total,
                'placed_at' => $order->placed_at->toISOString(),
                'items' => $order->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'line_total' => (string) $item->line_total,
                ]),
                'notifications' => $order->notificationDeliveries->map(fn ($delivery): array => [
                    'id' => $delivery->id,
                    'channel' => $delivery->channel,
                    'recipient' => $delivery->recipient,
                    'status' => $delivery->status,
                    'provider' => $delivery->provider,
                    'provider_message_id' => $delivery->provider_message_id,
                    'last_error' => $delivery->last_error,
                    'retryable' => data_get($delivery->metadata, 'dispatch_error') !== null || data_get($delivery->metadata, 'job_failure') !== null,
                    'queued_at' => $delivery->queued_at?->toISOString(),
                    'sent_at' => $delivery->sent_at?->toISOString(),
                    'delivered_at' => $delivery->delivered_at?->toISOString(),
                    'read_at' => $delivery->read_at?->toISOString(),
                    'failed_at' => $delivery->failed_at?->toISOString(),
                ]),
                'payments' => $order->paymentTransactions->map(fn ($payment): array => [
                    'id' => $payment->id,
                    'gateway' => $payment->gateway,
                    'status' => $payment->status,
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'created_at' => $payment->created_at?->toISOString(),
                ]),
                'history' => $order->statusHistories->map(fn ($history): array => [
                    'id' => $history->id,
                    'from_status' => $history->from_status,
                    'to_status' => $history->to_status,
                    'note' => $history->note,
                    'actor' => $history->user?->name,
                    'created_at' => $history->created_at?->toISOString(),
                ]),
                'timeline' => $timeline,
                'preparation' => [
                    'status' => $order->preparation_status ?? 'not_started',
                    'checklist' => $order->preparation_checklist ?? [],
                    'package_weight_grams' => $order->package_weight_grams,
                    'package_length_cm' => $order->package_length_cm,
                    'package_width_cm' => $order->package_width_cm,
                    'package_height_cm' => $order->package_height_cm,
                    'package_count' => $order->package_count ?? 1,
                    'notes' => $order->preparation_notes,
                    'started_at' => $order->preparation_started_at?->toISOString(),
                    'ready_at' => $order->preparation_ready_at?->toISOString(),
                    'can_update' => $order->status === 'processing' && $order->payment_status === 'paid',
                ],
                'next_status' => match (true) {
                    $order->payment_status === 'paid' && $order->status === 'processing' && $order->preparation_status === 'ready' => 'shipped',
                    $order->payment_status === 'paid' && $order->status === 'shipped' => 'delivered',
                    default => null,
                },
            ],
        ]);
    }

    public function updateStatus(
        Request $request,
        Team $team,
        Store $store,
        Order $order,
        StoreOrderStatusService $statusService,
        OrderNotificationService $notificationService,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['shipped', 'delivered'])],
            'note' => ['required_if:status,delivered', 'nullable', 'string', 'max:1000'],
            'tracking_number' => ['required_if:status,shipped', 'nullable', 'string', 'max:100'],
            'tracking_url' => ['nullable', 'url', 'regex:/^https?:\/\//i', 'max:2048'],
        ]);

        $statusService->transition(
            $store,
            $order,
            $request->user('web'),
            $validated['status'],
            $validated['note'] ?? null,
            $validated['tracking_number'] ?? null,
            $validated['tracking_url'] ?? null,
        );
        $notificationService->queueOrderStatusUpdated((int) $order->id, $validated['status']);

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Order status updated.'));
    }

    public function updatePreparation(
        Request $request,
        Team $team,
        Store $store,
        Order $order,
        OrderPreparationService $preparationService,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        $validated = $request->validate([
            'preparation_status' => ['required', Rule::in(['in_progress', 'ready'])],
            'preparation_checklist' => ['nullable', 'array:items_verified,stock_verified,items_picked,quality_checked,packed,label_prepared,handover_ready'],
            'preparation_checklist.items_verified' => ['sometimes', 'boolean'],
            'preparation_checklist.stock_verified' => ['sometimes', 'boolean'],
            'preparation_checklist.items_picked' => ['sometimes', 'boolean'],
            'preparation_checklist.quality_checked' => ['sometimes', 'boolean'],
            'preparation_checklist.packed' => ['sometimes', 'boolean'],
            'preparation_checklist.label_prepared' => ['sometimes', 'boolean'],
            'preparation_checklist.handover_ready' => ['sometimes', 'boolean'],
            'package_weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'package_length_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'package_width_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'package_height_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'package_count' => ['required', 'integer', 'min:1', 'max:100'],
            'preparation_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $preparationService->update($store, $order, $validated);

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Order preparation updated.'));
    }

    public function createShipmentSimulation(Team $team, Store $store, Order $order, ShipmentBookingService $bookingService): RedirectResponse
    {
        $this->authorizeOrder($team, $store, $order);
        $bookingService->createSimulation($store, $order);

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Simulated shipment booked. The tracking number is not valid with a real courier.'));
    }

    public function confirmShipmentHandover(
        Request $request,
        Team $team,
        Store $store,
        Order $order,
        ShipmentHandoverService $handoverService,
        OrderNotificationService $notificationService,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        $validated = $request->validate([
            'shipping_handover_method' => ['required', Rule::in(['pickup', 'drop_off', 'simulation'])],
            'tracking_number' => ['required', 'string', 'max:100'],
            'tracking_url' => ['nullable', 'url', 'regex:/^https?:\\/\\//i', 'max:2048'],
            'shipping_handover_recipient' => ['nullable', 'string', 'max:120'],
            'shipping_handover_reference' => ['nullable', 'string', 'max:100'],
            'shipping_handover_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $handoverService->confirm($store, $order, $request->user('web'), $validated);
        $notificationService->queueOrderStatusUpdated((int) $order->id, 'shipped');

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Shipment handover confirmed.'));
    }

    public function advanceShipmentSimulation(Team $team, Store $store, Order $order, Request $request, ShipmentSimulationService $simulationService): RedirectResponse
    {
        $this->authorizeOrder($team, $store, $order);
        $simulationService->advance($store, $order, $request->user('web'));

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Simulated shipment status advanced.'));
    }

    public function retryNotifications(Team $team, Store $store, Order $order, OrderNotificationService $notificationService): RedirectResponse
    {
        $this->authorizeOrder($team, $store, $order);

        abort_unless($order->payment_status === 'paid', 422, 'Only paid orders can retry order notifications.');

        $hasRetryableDelivery = $order->notificationDeliveries()
            ->where(function ($query): void {
                $query->whereNotNull('metadata->dispatch_error')
                    ->orWhereNotNull('metadata->job_failure');
            })
            ->exists();

        abort_unless($hasRetryableDelivery, 409, 'No retryable notification failures were found.');

        $notificationService->retryFailedNotifications((int) $order->id);

        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ])->with('success', __('Retry queued for failed order notifications.'));
    }

    private function authorizeStore(Team $team, Store $store): void
    {
        abort_unless((int) $store->team_id === (int) $team->id, 404);
        Gate::authorize('update', $store);
    }

    private function authorizeOrder(Team $team, Store $store, Order $order): void
    {
        $this->authorizeStore($team, $store);
        abort_unless((int) $order->store_id === (int) $store->id, 404);
    }
}
