<?php

namespace App\Http\Controllers\Storefront;

use App\Contracts\Shipping\ShippingProvider;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ShipmentTrackingEvent;
use App\Services\Orders\OrderTimelinePresenter;
use App\Services\Shipping\ShipmentSimulationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class OrderTrackingController extends Controller
{
    public function showLookupForm(): SymfonyResponse
    {
        return Inertia::render('storefront/order-tracking-lookup')->toResponse(request());
    }

    public function lookup(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'contact' => ['required', 'string', 'max:180'],
        ]);

        $orderNumber = trim($validated['order_number']);
        $contact = trim($validated['contact']);
        $orderQuery = Order::query()->where('order_number', $orderNumber);

        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $order = $orderQuery->whereRaw('LOWER(customer_email) = ?', [mb_strtolower($contact)])->first();
        } else {
            $digits = preg_replace('/\\D+/', '', $contact) ?? '';
            if (strlen($digits) < 8 || strlen($digits) > 15) {
                $order = null;
            } else {
                $phoneVariants = [$digits, $digits];
                if (str_starts_with($digits, '62')) {
                    $phoneVariants[1] = '0'.substr($digits, 2);
                } elseif (str_starts_with($digits, '0')) {
                    $phoneVariants[1] = '62'.substr($digits, 1);
                }

                $order = $orderQuery
                    ->whereRaw("REGEXP_REPLACE(customer_phone, '[^0-9]', '') IN (?, ?)", $phoneVariants)
                    ->first();
            }
        }

        if ($order === null) {
            return back()
                ->withErrors(['lookup' => 'Kode pesanan atau email/nomor HP tidak cocok.'])
                ->withInput(['order_number' => $orderNumber]);
        }

        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        return to_route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]);
    }

    public function confirmSimulatedReceipt(Request $request, string $orderNumber, ShipmentSimulationService $simulationService): \Illuminate\Http\RedirectResponse
    {
        $token = (string) $request->input('token', '');
        $appKey = (string) config('app.key');
        abort_if($token === '' || $appKey === '', 404);
        $expectedToken = hash_hmac('sha256', 'order-tracking|'.$orderNumber, $appKey);
        abort_unless(hash_equals($expectedToken, $token), 404);

        $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
        $simulationService->confirmCustomerReceipt($order);

        return to_route('storefront.orders.track', ['orderNumber' => $orderNumber, 'token' => $token])
            ->with('success', 'Penerimaan paket berhasil dikonfirmasi.');
    }

    public function show(Request $request, string $orderNumber, ShippingProvider $shippingProvider): SymfonyResponse
    {
        $token = (string) $request->query('token', '');
        $appKey = (string) config('app.key');
        abort_if($token === '' || $appKey === '', 404);

        $expectedToken = hash_hmac('sha256', 'order-tracking|'.$orderNumber, $appKey);
        abort_unless(hash_equals($expectedToken, $token), 404);

        $order = Order::query()
            ->with([
                'store:id,name,currency',
                'statusHistories' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'paymentTransactions' => fn ($query) => $query->select(['id', 'order_id', 'status', 'paid_at', 'created_at'])->orderByDesc('created_at'),
                'refundRequests' => fn ($query) => $query->select([
                    'id', 'order_id', 'status', 'reason', 'refund_reference', 'result_notes', 'return_status',
                    'created_at', 'reviewed_at', 'return_received_at', 'return_inspected_at', 'return_notes', 'resolved_at',
                ])->orderByDesc('created_at'),
            ])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $tracking = null;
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
                if ($tracking === []) {
                    $tracking = null;
                }
            } catch (Throwable) {
                $tracking = null;
            }
        }

        $trackingEvents = collect(data_get($tracking, 'manifest', []))
            ->map(fn (array $event): array => [
                'description' => (string) ($event['manifest_description'] ?? ''),
                'city' => (string) ($event['city_name'] ?? ''),
                'occurred_at' => trim((string) ($event['manifest_date'] ?? '').' '.(string) ($event['manifest_time'] ?? '')),
            ])
            ->filter(fn (array $event): bool => $event['description'] !== '' || $event['occurred_at'] !== '')
            ->sortBy('occurred_at')
            ->values();

        $simulationEvents = $order->shipmentTrackingEvents()->where('source', 'simulation')->get();
        $timelineEvents = $simulationEvents->map(fn (ShipmentTrackingEvent $event): array => [
            'description' => $event->description,
            'city' => $event->city,
            'occurred_at' => $event->occurred_at?->toISOString() ?? '',
            'source' => 'simulation',
            'status' => $event->status,
        ])->all();
        $timeline = app(OrderTimelinePresenter::class)->present($order, [...$trackingEvents->all(), ...$timelineEvents]);

        $response = Inertia::render('storefront/order-tracking', [
            'store' => [
                'name' => $order->store->name,
                'currency' => $order->currency,
            ],
            'order' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'placed_at' => $order->placed_at->toISOString(),
                'shipped_at' => $order->shipped_at?->toISOString(),
                'delivered_at' => $order->delivered_at?->toISOString(),
                'estimated_delivery_start_at' => $order->estimated_delivery_start_at?->toISOString(),
                'estimated_delivery_end_at' => $order->estimated_delivery_end_at?->toISOString(),
                'shipping_courier' => $order->shipping_courier,
                'shipping_service' => $order->shipping_service,
                'tracking_number' => $order->shipping_tracking_number,
                'shipping_mode' => $order->shipping_mode,
                'is_simulated_shipment' => $order->shipping_mode === 'simulation' || $order->shipping_handover_method === 'simulation',
                'tracking_url' => $order->shipping_tracking_url,
                'tracking_status' => data_get($tracking, 'summary.status')
                    ?? data_get($tracking, 'delivery_status.status'),
                'courier_delivered_at' => trim((string) data_get($tracking, 'delivery_status.pod_date', '').' '.(string) data_get($tracking, 'delivery_status.pod_time', '')) ?: null,
                'courier_received_by' => data_get($tracking, 'delivery_status.pod_receiver'),
                'tracking_events' => $trackingEvents,
                'timeline' => $timeline,
                'tracking_token' => $token,
                'customer_can_confirm_delivery' => ! app()->environment('production')
                    && $order->status === 'shipped'
                    && $order->shipping_mode === 'simulation'
                    && $order->shipping_handover_method === 'simulation'
                    && $simulationEvents->contains('event_key', 'out_for_delivery'),
                'destination' => $order->shipping_destination_label,
                'history' => $order->statusHistories->map(fn ($history): array => [
                    'status' => $history->to_status,
                    'note' => $history->note,
                    'created_at' => $history->created_at?->toISOString(),
                ]),
            ],
        ]);

        $response = $response->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}