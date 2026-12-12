<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user('web');
        $team = $user->currentTeam;
        abort_unless($team !== null, 404);

        $email = strtolower($user->email);
        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => ['name' => $invitation->team->name, 'slug' => $invitation->team->slug],
            ]);

        $stores = $team->stores()->latest()->get();
        $storeIds = $stores->modelKeys();
        $orders = Order::query()->whereIn('store_id', $storeIds);
        $paidRevenueByCurrency = (clone $orders)->where('payment_status', 'paid')
            ->selectRaw('currency, SUM(total) as amount')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get()
            ->map(fn ($row): array => ['currency' => $row->currency, 'amount' => number_format((float) $row->amount, 2, '.', '')]);

        $storeSummaries = $stores->map(function (Store $store): array {
            $storeOrders = Order::query()->where('store_id', $store->id);

            return [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'status' => $store->status,
                'currency' => $store->currency,
                'total_orders' => (clone $storeOrders)->count(),
                'pending_orders' => (clone $storeOrders)->where('status', 'pending')->count(),
                'paid_orders' => (clone $storeOrders)->where('payment_status', 'paid')->count(),
                'active_products' => Product::query()->where('store_id', $store->id)->where('status', 'active')->count(),
                'can_manage' => Gate::allows('update', $store),
            ];
        })->values();

        $recentOrders = (clone $orders)
            ->with('store:id,name,team_id')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total' => (string) $order->total,
                'currency' => $order->currency,
                'store_id' => $order->store_id,
                'store_name' => $order->store?->name,
                'placed_at' => $order->placed_at?->toISOString(),
            ]);

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'team' => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug],
            'storesUrl' => route('teams.stores.index', ['team' => $team->slug]),
            'stats' => [
                'total_stores' => $stores->count(),
                'active_stores' => $stores->where('status', 'active')->count(),
                'total_orders' => (clone $orders)->count(),
                'pending_orders' => (clone $orders)->where('status', 'pending')->count(),
                'paid_orders' => (clone $orders)->where('payment_status', 'paid')->count(),
                'paid_revenue_by_currency' => $paidRevenueByCurrency,
            ],
            'stores' => $storeSummaries,
            'recentOrders' => $recentOrders,
        ]);
    }
}
