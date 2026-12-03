<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CustomerWishlist;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Storefront\CartService;
use App\Services\Storefront\CartSessionService;
use App\Support\Stores\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ShopController extends Controller
{
    public function __invoke(Request $request, StoreContext $context, CartService $carts, CartSessionService $cartSessions): SymfonyResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'gte:min_price'],
            'availability' => ['nullable', 'in:in_stock'],
            'sort' => ['nullable', 'in:latest,oldest,price_asc,price_desc,name_asc,name_desc'],
            'per_page' => ['nullable', 'integer', 'in:12,24,48'],
        ]);

        $categories = $store->categories()
            ->where('is_active', true)
            ->whereHas('products', fn ($query) => $query->where('status', 'active'))
            ->withCount(['products' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $query = $store->products()->where('status', 'active')->withAvg('reviews', 'rating')->withCount('reviews')
            ->with([
                'category:id,name,slug',
                'images:id,product_id,path,alt_text,is_primary,sort_order',
                'variants' => fn ($variants) => $variants->where('is_active', true)->with('inventory'),
            ]);

        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $query->where(fn ($products) => $products->where('name', 'like', '%'.$term.'%')
                ->orWhere('description', 'like', '%'.$term.'%'));
        }

        if (filled($filters['category'] ?? null)) {
            $query->whereHas('category', fn ($category) => $category->where('slug', $filters['category'])->where('is_active', true));
        }

        if (isset($filters['min_price'])) $query->where('price', '>=', $filters['min_price']);
        if (isset($filters['max_price'])) $query->where('price', '<=', $filters['max_price']);
        if (($filters['availability'] ?? null) === 'in_stock') {
            $query->where(fn ($products) => $products->where('track_inventory', false)
                ->orWhereHas('variants', fn ($variants) => $variants->where('is_active', true)
                    ->whereHas('inventory', fn ($inventory) => $inventory->whereColumn('quantity', '>', 'reserved_quantity'))));
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->oldest(),
            'price_asc' => $query->orderBy('price')->orderByDesc('created_at'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('created_at'),
            'name_asc' => $query->orderBy('name'),
            'name_desc' => $query->orderByDesc('name'),
            default => $query->latest(),
        };

        $customer = $request->user('customer');
        $wishlistedProductIds = $customer !== null && (int) $customer->store_id === (int) $store->id
            ? CustomerWishlist::query()->where('store_id', $store->id)->where('customer_id', $customer->id)->pluck('product_id')->all()
            : [];

        $products = $query->paginate((int) ($filters['per_page'] ?? 12))->withQueryString()->through(
            fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'category' => $product->category?->name,
                'price' => $product->price,
                'compare_at_price' => $product->compare_at_price,
                'rating' => round((float) ($product->reviews_avg_rating ?? 0), 1),
                'reviews_count' => (int) ($product->reviews_count ?? 0),
                'is_wishlisted' => in_array($product->id, $wishlistedProductIds, true),
                'image_url' => ($image = $product->images->firstWhere('is_primary', true) ?? $product->images->first())
                    ? Storage::disk('public')->url($image->path) : null,
                'in_stock' => ! $product->track_inventory || $product->variants->contains(
                    fn (ProductVariant $variant): bool => (($variant->inventory->quantity ?? 0) - ($variant->inventory->reserved_quantity ?? 0)) > 0,
                ),
            ],
        );

        $settings = $store->storefrontSettings();
        $response = Inertia::render('storefront/shop', [
            'store' => [
                'name' => $store->name,
                'currency' => $store->currency,
                'logo_url' => filled($settings['logo_path'] ?? null) ? Storage::disk('public')->url($settings['logo_path']) : null,
                'primary_color' => $settings['primary_color'] ?? '#fcb800',
                'accent_color' => $settings['accent_color'] ?? '#222222',
            ],
            'categories' => $categories,
            'products' => $products,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'category' => $filters['category'] ?? '',
                'min_price' => $filters['min_price'] ?? '',
                'max_price' => $filters['max_price'] ?? '',
                'availability' => $filters['availability'] ?? '',
                'sort' => $filters['sort'] ?? 'latest',
                'per_page' => (string) ($filters['per_page'] ?? 12),
            ],
            'cart_count' => $carts->countForSession($store, $cartSessions->id($request)),
        ])->toResponse($request);

        return $cartSessions->attach($response, $request);
    }
}
