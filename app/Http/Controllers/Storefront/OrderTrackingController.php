<?php

namespace App\Http\Controllers\Storefront;

use App\Contracts\Shipping\ShippingProvider;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class OrderTrackingController extends Controller
{
    public function show(Request $request, string $orderNumber, ShippingProvider $shippingProvider): SymfonyResponse
    {
        $token = (string) $request->query('token', '');
        $appKey = (string) config('app.key');
        abort_if($token === '' || $appKey === '', 404);

        $expectedToken = hash_hmac('sha256', 'order-tracking|'.$orderNumber, $appKey);
        abort_unless(hash_equals($expectedToken, $token), 404);

        $order = Order::query()
            ->with(['store:id,name,currency', 'statusHistories' => fn ($query) => $query
                ->orderBy('created_at')->orderBy('id')])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $tracking = null;
        $canFetchLiveTracking = app()->environment('production')
            && config('shipping.tracking_enabled') === true;

        if ($canFetchLiveTracking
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
                'tracking_url' => $order->shipping_tracking_url,
                'tracking_status' => data_get($tracking, 'summary.status')
                    ?? data_get($tracking, 'delivery_status.status'),
                'courier_delivered_at' => trim((string) data_get($tracking, 'delivery_status.pod_date', '').' '.(string) data_get($tracking, 'delivery_status.pod_time', '')) ?: null,
                'courier_received_by' => data_get($tracking, 'delivery_status.pod_receiver'),
                'tracking_events' => $trackingEvents,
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