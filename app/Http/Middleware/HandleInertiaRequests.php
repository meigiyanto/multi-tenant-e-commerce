<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\Category;
use App\Models\CustomerWishlist;
use App\Services\Storefront\CartService;
use App\Services\Storefront\CartSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $platformUser = $request->user('web');
        $isStorefront = $request->routeIs('storefront.*');
        $customer = null;
        if ($isStorefront) {
            $store = $request->attributes->get('store');
            $storeId = $store?->id ?? StoreDomain::query()
                ->where('domain', Str::lower($request->getHost()))
                ->value('store_id');
            $authenticatedCustomer = $request->user('customer');
            if ($authenticatedCustomer !== null && $storeId !== null && (int) $authenticatedCustomer->store_id === (int) $storeId) {
                $customer = $authenticatedCustomer;
            }
        }
        $user = $isStorefront ? $customer : $platformUser;
        $storefrontHeader = null;
        $storefrontCategories = [];
        if ($isStorefront) {
            $store ??= $storeId !== null ? Store::query()->find($storeId) : null;
            if ($store !== null) {
                $storefrontCategories = Category::query()
                    ->where('store_id', $store->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug']);

                if ($storefrontCategories->isEmpty()) {
                    $storefrontCategories = $store->products()
                        ->where('status', 'active')
                        ->whereNotNull('category_id')
                        ->with('category:id,name,slug')
                        ->get()
                        ->pluck('category')
                        ->filter()
                        ->unique('id')
                        ->values();
                }
                $settings = $store->storefrontSettings();
                $storefrontHeader = [
                    'logo_url' => filled($settings['logo_path'] ?? null) ? Storage::disk('public')->url($settings['logo_path']) : null,
                    'cart_count' => app(CartService::class)->countForSession($store, app(CartSessionService::class)->id($request)),
                    'wishlist_count' => $customer !== null ? CustomerWishlist::query()->where('store_id', $store->id)->where('customer_id', $customer->id)->count() : 0,
                ];
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // '' on the subdomain storefront, '/toko/{slug}' on the
            // path-based demo storefront. Frontend links prefix with it
            // so path mode never jumps to a localhost subdomain.
            'storefrontBasePath' => $request->routeIs('storefront.path.*')
                ? '/toko/'.$request->route('storeSlug')
                : '',
            'storefrontHeader' => $storefrontHeader,
            'storefrontCategories' => $storefrontCategories,
            'auth' => [
                'user' => $user,
                'isPlatformAdmin' => ! $isStorefront && ($platformUser?->isPlatformAdmin() ?? false),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'platformNotifications' => fn () => ! $isStorefront && ($platformUser?->isPlatformAdmin() ?? false) ? [
                'unread_count' => $platformUser->unreadNotifications()->count(),
            ] : ['unread_count' => 0],
            'currentTeam' => fn () => ! $isStorefront && $platformUser?->currentTeam ? $platformUser->toUserTeam($platformUser->currentTeam) : null,
            'teams' => fn () => ! $isStorefront ? ($platformUser?->toUserTeams(includeCurrent: true)->values()->all() ?? []) : [],
        ];
    }
}
