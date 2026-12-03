<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Stores\StoreContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerOrderController extends Controller
{
    public function index(Request $request, StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);

        $orderRecords = Order::query()
            ->where('store_id', $store->id)
            ->where('customer_id', $request->user('customer')->id)
            ->with(['store:id,name', 'items.product.images', 'refundRequests:id,order_id,status,reason,refund_reference,result_notes,created_at'])
            ->withCount('items')
            ->latest('placed_at')
            ->latest('id')
            ->get();

        $orderedProducts = $orderRecords
            ->where('payment_status', 'paid')
            ->flatMap(fn (Order $order) => $order->items->map(fn ($item) => [
                'item' => $item,
                'order' => $order,
            ]))
            ->groupBy(fn (array $entry): int => $entry['item']->product_id)
            ->map(function ($entries): array {
                $latestEntry = $entries->sortByDesc(fn (array $entry) => $entry['order']->placed_at)->first();
                $item = $latestEntry['item'];
                $product = $item->product;
                $image = $product?->images->firstWhere('is_primary', true) ?? $product?->images->first();

                return [
                    'product_id' => $item->product_id,
                    'name' => $item->product_name,
                    'image_url' => $image ? Storage::disk('public')->url($image->path) : null,
                    'product_url' => $product && $product->status === 'active' ? '/products/'.$product->slug : null,
                    'quantity' => $entries->sum(fn (array $entry): int => (int) $entry['item']->quantity),
                    'orders_count' => $entries->pluck('order.id')->unique()->count(),
                    'last_ordered_at' => $latestEntry['order']->placed_at?->toISOString(),
                    'unit_price' => $item->unit_price,
                    'currency' => $latestEntry['order']->currency,
                ];
            })
            ->sortByDesc('last_ordered_at')
            ->values();

        $orders = $orderRecords->map(fn (Order $order): array => [
            'order_number' => $order->order_number,
            'store_name' => $order->store->name,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'items_count' => $order->items_count,
            'total' => $order->total,
            'currency' => $order->currency,
            'placed_at' => $order->placed_at->toISOString(),
            'tracking_url' => route('storefront.orders.track', [
                'orderNumber' => $order->order_number,
                'token' => hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key')),
            ]),
            'can_request_refund' => $order->payment_status === 'paid'
                && $order->paymentTransactions()->where('status', 'paid')->whereNotNull('paid_at')->exists()
                && $order->refundRequests->whereIn('status', ['requested', 'under_review', 'processing', 'refunded'])->isEmpty(),
            'refund_request' => $order->refundRequests->sortByDesc('created_at')->first()?->only([
                'status', 'reason', 'refund_reference', 'result_notes', 'created_at',
            ]),
        ]);

        return Inertia::render('storefront/account/orders', [
            'store' => ['name' => $store->name, 'currency' => $store->currency],
            'orders' => $orders,
            'ordered_products' => $orderedProducts,
        ]);
    }
}
