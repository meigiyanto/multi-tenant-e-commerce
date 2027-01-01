<?php

namespace App\Http\Middleware;

use App\Enums\StoreStatus;
use App\Enums\TeamStatus;
use App\Models\Store;
use App\Support\Stores\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the storefront from a /toko/{slug} path.
 *
 * Demo fallback for single-host tunnels where store subdomains do not
 * resolve. Same strictness as domain resolution: only an active store
 * in an active team is served, anything else is a 404.
 */
class ResolveStoreFromPath
{
    public function __construct(
        private readonly StoreContext $context,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('storeSlug');

        $store = Store::query()
            ->with('team')
            ->where('slug', $slug)
            ->where('status', StoreStatus::Active->value)
            ->whereHas('team', fn ($query) => $query
                ->where('status', TeamStatus::Active->value))
            ->first();

        if ($store === null) {
            abort(404);
        }

        $this->context->setPathStore($store);

        $request->attributes->set('store', $store);
        $request->attributes->set('team', $store->team);

        return $next($request);
    }
}
