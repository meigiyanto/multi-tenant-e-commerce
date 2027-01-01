<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CustomerWishlist;
use App\Models\Product;
use App\Models\ProductReview;
use App\Support\Stores\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerEngagementController extends Controller
{
    public function wishlist(string $storeSubdomain, Request $request, StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $items = CustomerWishlist::query()->where('store_id', $store->id)
            ->where('customer_id', $request->user('customer')->id)
            ->with(['product.images', 'product.category'])
            ->latest()->get()->map(fn (CustomerWishlist $item) => $this->card($item->product));

        return Inertia::render('storefront/wishlist', ['store' => ['name' => $store->name, 'currency' => $store->currency], 'products' => $items]);
    }

    public function addWishlist(string $storeSubdomain, Request $request, StoreContext $context, string $slug): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $product = $store->products()->where('status', 'active')->where('slug', $slug)->firstOrFail();
        CustomerWishlist::query()->firstOrCreate(['store_id' => $store->id, 'customer_id' => $request->user('customer')->id, 'product_id' => $product->id]);

        return back()->with('success', 'Product added to your wishlist.');
    }

    public function removeWishlist(string $storeSubdomain, Request $request, StoreContext $context, int $product): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        CustomerWishlist::query()->where('store_id', $store->id)->where('customer_id', $request->user('customer')->id)->where('product_id', $product)->delete();

        return back()->with('success', 'Product removed from your wishlist.');
    }

    public function compare(string $storeSubdomain, Request $request, StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);
        /** @var array<int, mixed> $compareIds */
        $compareIds = $request->session()->get('storefront_compare', []);
        $ids = collect($compareIds)->map(fn ($id) => (int) $id)->unique()->take(4);
        $products = $store->products()->where('status', 'active')->whereIn('id', $ids)->with(['category', 'images'])->get()
            ->map(fn (Product $product) => $this->card($product));

        return Inertia::render('storefront/compare', ['store' => ['name' => $store->name, 'currency' => $store->currency], 'products' => $products]);
    }

    public function addCompare(string $storeSubdomain, Request $request, StoreContext $context, string $slug): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $product = $store->products()->where('status', 'active')->where('slug', $slug)->firstOrFail();
        /** @var array<int, mixed> $compareIds */
        $compareIds = $request->session()->get('storefront_compare', []);
        $ids = collect($compareIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $store->products()->whereKey($id)->where('status', 'active')->exists())->unique();
        if (! $ids->contains($product->id) && $ids->count() >= 4) {
            return back()->withErrors(['compare' => 'You can compare up to 4 products at a time.']);
        }
        $request->session()->put('storefront_compare', $ids->push($product->id)->unique()->values()->all());

        return back()->with('success', 'Product added to comparison.');
    }

    public function removeCompare(string $storeSubdomain, Request $request, int $product): RedirectResponse
    {
        /** @var array<int, mixed> $compareIds */
        $compareIds = $request->session()->get('storefront_compare', []);
        $request->session()->put('storefront_compare', collect($compareIds)->reject(fn ($id) => (int) $id === $product)->values()->all());

        return back();
    }

    public function review(string $storeSubdomain, Request $request, StoreContext $context, string $slug): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'title' => ['nullable', 'string', 'max:120'], 'body' => ['required', 'string', 'min:10', 'max:3000']]);
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $product = $store->products()->where('status', 'active')->where('slug', $slug)->firstOrFail();
        $order = $customer->orders()->where('store_id', $store->id)->where('payment_status', 'paid')
            ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
            ->latest('placed_at')->first();
        if (! $order) {
            return back()->withErrors(['review' => 'A verified purchase with successful payment is required to review this product.']);
        }
        ProductReview::query()->updateOrCreate(
            ['store_id' => $store->id, 'customer_id' => $customer->id, 'product_id' => $product->id],
            ['order_id' => $order->id, 'rating' => $data['rating'], 'title' => $data['title'] ?? null, 'body' => $data['body']],
        );

        return back()->with('success', 'Thank you. Your review has been submitted.');
    }

    /** @return array<string, mixed> */
    private function card(Product $product): array
    {
        $image = $product->images->firstWhere('is_primary', true) ?? $product->images->first();

        return ['id' => $product->id, 'name' => $product->name, 'slug' => $product->slug, 'price' => $product->price,
            'description' => $product->description, 'category' => $product->category?->name,
            'image_url' => $image ? $image->url() : null];
    }
}
