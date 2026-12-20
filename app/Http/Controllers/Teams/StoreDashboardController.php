<?php

namespace App\Http\Controllers\Teams;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\Team;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StoreDashboardController extends Controller
{
    public function __invoke(Request $request, Team $team, Store $store, StoreCredentialResolver $credentials): Response
    {
        abort_unless((int) $store->team_id === (int) $team->id, 404);
        Gate::authorize('update', $store);

        $orders = Order::query()->where('store_id', $store->id);

        $paidRevenue = (string) ((clone $orders)->where('payment_status', 'paid')->sum('total'));
        [$revenueWhole, $revenueFraction] = array_pad(explode('.', $paidRevenue, 2), 2, '');
        $paidRevenue = $revenueWhole.'.'.str_pad(substr($revenueFraction, 0, 2), 2, '0');

        $stats = [
            'total_orders' => (clone $orders)->count(),
            'pending_orders' => (clone $orders)->where('status', 'pending')->count(),
            'paid_orders' => (clone $orders)->where('payment_status', 'paid')->count(),
            'paid_revenue' => $paidRevenue,
            'active_products' => Product::query()
                ->where('store_id', $store->id)
                ->where('status', 'active')
                ->count(),
        ];

        $recentOrderRecords = (clone $orders)
            ->withCount('items')
            ->orderByDesc('placed_at')
            ->limit(8)
            ->get();
        $recentOrders = $recentOrderRecords->map(fn (Order $order): array => [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'customer_name' => $order->customer_name,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'total' => (string) $order->total,
            'currency' => $order->currency,
            'items_count' => (int) $order->items_count,
            'placed_at' => $order->placed_at->toISOString(),
        ]);

        return Inertia::render('stores/dashboard', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug],
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'currency' => $store->currency,
            ],
            'stats' => $stats,
            'recentOrders' => $recentOrders,
            'setupWarnings' => $this->setupWarnings($store, $credentials),
            'unreadNotifications' => $request->user()->unreadNotifications()->where('data->store_id', $store->id)->count(),
        ]);
    }

    /**
     * Configuration gaps that would break checkout, shown only to the
     * merchant who manages this store. Only presence is reported, never
     * credential values.
     *
     * @return list<array{key: string, message: string}>
     */
    private function setupWarnings(Store $store, StoreCredentialResolver $credentials): array
    {
        $warnings = [];

        if ((int) data_get($store->settings ?? [], 'shipping.origin_destination_id', 0) < 1) {
            $warnings[] = [
                'key' => 'shipping_origin',
                'message' => 'Shipping origin is not configured. Set it in store settings; the store cannot be activated or quote courier rates without it.',
            ];
        }

        if (! $store->hasPickupSettings()) {
            $warnings[] = [
                'key' => 'shipping_pickup',
                'message' => 'Courier pickup address is not configured. Add the shipper name, phone, and pickup address in store settings; automatic courier booking needs them, manual shipment recording still works without them.',
            ];
        }

        $status = $credentials->status($store);

        if (! $status['rajaongkir']['configured']) {
            $warnings[] = [
                'key' => 'shipping_api_key',
                'message' => 'No RajaOngkir API key is configured for this store or the platform, so shipping rates cannot be calculated at checkout. Add your own key in store settings.',
            ];
        }

        if (! $status['midtrans']['configured']) {
            $warnings[] = [
                'key' => 'payment_keys',
                'message' => 'No Midtrans keys are configured for this store or the platform, so customers cannot complete payment. Add your own keys in store settings.',
            ];
        }

        // Stage 5 fallback must never be silent on a live store: while a
        // group still resolves to the platform, settlement/balance belong
        // to the platform account, not this merchant.
        if ($store->status === 'active') {
            $platformGroups = [];
            if ($status['midtrans']['source'] === StoreCredentialResolver::SOURCE_PLATFORM) {
                $platformGroups[] = 'Midtrans payments settle to the platform account';
            }
            if ($status['rajaongkir']['source'] === StoreCredentialResolver::SOURCE_PLATFORM) {
                $platformGroups[] = 'RajaOngkir rates use the platform API quota';
            }
            if ($status['komerce']['source'] === StoreCredentialResolver::SOURCE_PLATFORM) {
                $platformGroups[] = 'courier bookings deduct the platform Komerce balance';
            }

            if ($platformGroups !== []) {
                $warnings[] = [
                    'key' => 'platform_credentials',
                    'message' => 'This active store still uses platform credentials: '.implode('; ', $platformGroups).'. Add your own credentials in store settings so money and balances are yours.',
                ];
            }
        }

        return $warnings;
    }
}
