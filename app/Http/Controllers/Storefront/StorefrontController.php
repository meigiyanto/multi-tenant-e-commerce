<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Storefront\CartService;
use App\Services\Storefront\CartSessionService;
use App\Support\Stores\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class StorefrontController extends Controller
{
    public function __invoke(Request $request, StoreContext $context, CartService $carts, CartSessionService $cartSessions): SymfonyResponse
    {
        $store = $context->store();

        abort_if($store === null, 404);

        $settings = $store->storefrontSettings();
        $categories = $store->categories()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        if ($categories->isEmpty()) {
            $categories = $store->products()
                ->where('status', 'active')
                ->whereNotNull('category_id')
                ->with('category:id,name,slug')
                ->get()
                ->pluck('category')
                ->filter()
                ->unique('id')
                ->values();
        }

        $productsQuery = $store->products()
            ->where('status', 'active');

        if ($categorySlug = $request->query('category')) {
            $productsQuery->whereHas('category', fn ($query) => $query->where('slug', $categorySlug));
        }

        $products = $productsQuery
            ->with([
                'category:id,name,slug',
                'images:id,product_id,path,alt_text,is_primary,sort_order',
                'variants' => fn ($query) => $query->where('is_active', true)->with('inventory'),
            ])
            ->latest()
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'category' => $product->category?->name,
                'price' => $product->price,
                'compare_at_price' => $product->compare_at_price,
                'image_url' => ($image = $product->images->firstWhere('is_primary', true) ?? $product->images->first())
                    ? Storage::disk('public')->url($image->path)
                    : null,
                'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'options' => $variant->options ?? [],
                    'price' => $variant->price ?? $product->price,
                    'stock' => $product->track_inventory ? max(0, ($variant->inventory->quantity ?? 0) - ($variant->inventory->reserved_quantity ?? 0)) : null,
                ])->values(),
                'in_stock' => ! $product->track_inventory || $product->variants->contains(
                    fn (ProductVariant $variant): bool => (($variant->inventory->quantity ?? 0) - ($variant->inventory->reserved_quantity ?? 0)) > 0,
                ),
            ]);

        $response = Inertia::render('storefront/index', [
            'store' => [
                'name' => $store->name,
                'slug' => $store->slug,
                'currency' => $store->currency,
                'description' => $settings['description'] ?? '',
                'logo_url' => filled($settings['logo_path'] ?? null) ? Storage::disk('public')->url($settings['logo_path']) : null,
                'banner_url' => filled($settings['banner_path'] ?? null) ? Storage::disk('public')->url($settings['banner_path']) : null,
                'primary_color' => $settings['primary_color'] ?? '#2563eb',
                'accent_color' => $settings['accent_color'] ?? '#0f172a',
                'navigation' => $settings['navigation'] ?? [],
                'contact' => array_merge(['email' => '', 'phone' => '', 'address' => ''], $settings['contact'] ?? []),
            ],
            'products' => $products,
            'categories' => $categories,
            'cart_count' => $carts->countForSession($store, $cartSessions->id($request)),
            'domain' => $context->domain()?->domain,
        ])->toResponse($request);

        return $cartSessions->attach($response, $request);
    }
}
