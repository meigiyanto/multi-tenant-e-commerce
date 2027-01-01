<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Stores\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

        $orders = $orderRecords->map(fn (Order $order): array => [
            'order_number' => $order->order_number,
            'store_name' => $order->store->name,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'items_count' => $order->items_count,
            'items' => $order->items->map(function ($item): array {
                $product = $item->product;
                $image = $product?->images->firstWhere('is_primary', true) ?? $product?->images->first();

                return [
                    'product_id' => $item->product_id,
                    'name' => $item->product_name,
                    'image_url' => $image ? Storage::disk('public')->url($image->path) : null,
                    'product_url' => $product && $product->status === 'active' ? '/products/'.$product->slug : null,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'options' => $item->options,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                ];
            })->values(),
            'total' => $order->total,
            'currency' => $order->currency,
            'placed_at' => $order->placed_at->toISOString(),
            'tracking_url' => route('storefront.orders.track', [
                'orderNumber' => $order->order_number,
                'token' => hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key')),
            ]),
            'can_confirm_receipt' => $order->status === 'delivered'
                && $order->customer_confirmed_at === null,
            'customer_confirmed_at' => $order->customer_confirmed_at?->toISOString(),
            'complaint_until' => $order->complaint_until?->toISOString(),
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
        ]);
    }

    /**
     * "Pesanan diterima": the customer's own receipt confirmation,
     * separate from the courier POD that moved the order to delivered.
     * Confirming closes the complaint window early; it never moves a
     * non-delivered order.
     */
    public function confirmReceipt(Request $request, string $storeSubdomain, string $orderNumber, StoreContext $context): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);

        $order = Order::query()
            ->where('store_id', $store->id)
            ->where('customer_id', $request->user('customer')->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        if ($order->status !== 'delivered') {
            throw ValidationException::withMessages([
                'order' => 'Pesanan belum berstatus delivered, jadi belum bisa dikonfirmasi diterima.',
            ]);
        }

        if ($order->customer_confirmed_at === null) {
            $order->update(['customer_confirmed_at' => now()]);
            $order->statusHistories()->create([
                'store_id' => $order->store_id,
                'user_id' => null,
                'from_status' => 'delivered',
                'to_status' => 'delivered',
                'note' => 'Customer confirmed receipt (Pesanan diterima).',
            ]);
        }

        return back()->with('success', 'Terima kasih, penerimaan pesanan terkonfirmasi.');
    }
}
