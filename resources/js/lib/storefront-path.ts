import { usePage } from '@inertiajs/react';

/**
 * Base path of the current storefront: '' on the subdomain storefront,
 * '/toko/{slug}' on the path-based demo storefront. Prefix internal
 * storefront links with it so path mode stays on the path.
 * `isPathDemo` is true in path mode, where cart/checkout/account are
 * intentionally unavailable (catalog browsing only).
 */
export function useStorefrontPath() {
    const { storefrontBasePath } = usePage<{
        storefrontBasePath?: string;
    }>().props;
    const basePath = storefrontBasePath ?? '';

    return {
        basePath,
        isPathDemo: basePath !== '',
        path: (suffix: string) => basePath + suffix,
    };
}
