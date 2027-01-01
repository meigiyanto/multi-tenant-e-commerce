import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, Home } from 'lucide-react';
import { useStorefrontPath } from '@/lib/storefront-path';
const labels: Record<string, string> = {
    shop: 'Shop',
    cart: 'Shopping cart',
    account: 'My account',
    orders: 'My orders',
    profile: 'My profile',
    'verify-email': 'Verify your email',
    login: 'Sign in',
    register: 'Register',
    checkout: 'Checkout',
};
export default function StorefrontBreadcrumb() {
    const { url } = usePage();
    const { path, basePath } = useStorefrontPath();
    const allSegments = url.split('?')[0].split('/').filter(Boolean);
    // Path demo: drop the leading toko/{slug} segments.
    const segments = basePath ? allSegments.slice(2) : allSegments;
    if (!segments.length) return null;
    const crumbs = segments.map((segment, index) => ({
        label:
            labels[segment] ??
            decodeURIComponent(segment)
                .replace(/[-_]/g, ' ')
                .replace(/\b\w/g, (letter) => letter.toUpperCase()),
        href: path('/' + segments.slice(0, index + 1).join('/')),
    }));
    return (
        <nav aria-label="Breadcrumb" className="mx-auto max-w-[1320px] px-4 pt-5 sm:px-6">
            <ol className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <li>
                    <Link href={path('/')} className="inline-flex items-center gap-1 transition hover:text-[#222]">
                        <Home className="h-3.5 w-3.5" />
                        Home
                    </Link>
                </li>
                {crumbs.map((crumb, index) => (
                    <li key={crumb.href} className="inline-flex items-center gap-2">
                        <ChevronRight className="h-3 w-3 text-slate-400" />
                        {index === crumbs.length - 1 ? (
                            <span aria-current="page" className="font-semibold text-[#333]">
                                {crumb.label}
                            </span>
                        ) : (
                            <Link href={crumb.href} className="transition hover:text-[#222]">
                                {crumb.label}
                            </Link>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
