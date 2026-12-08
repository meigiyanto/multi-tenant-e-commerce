import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import StorefrontHeader from '@/components/storefront/storefront-header';
import StorefrontFooter from '@/components/storefront/storefront-footer';
import StorefrontBreadcrumb from '@/components/storefront/storefront-breadcrumb';
import { useFlashToast } from '@/hooks/use-flash-toast';

type Props = {
    children: ReactNode;
    storeName: string;
    currency?: string;
    cartCount?: number;
    logoUrl?: string | null;
    title?: string;
};

export default function StorefrontShell({ children, storeName = 'Store', currency = 'IDR', cartCount = 0, logoUrl, title }: Props) {
    useFlashToast();
    const {
        storefrontHeader,
        storefrontCategories,
        categories: pageCategories,
    } = usePage<{
        categories?: { id: number; name: string; slug: string }[];
        storefrontCategories?: { id: number; name: string; slug: string }[];
        storefrontHeader?: {
            logo_url?: string | null;
            cart_count?: number;
        } | null;
    }>().props;
    const effectiveLogoUrl = logoUrl ?? storefrontHeader?.logo_url ?? null;
    const effectiveCartCount = storefrontHeader?.cart_count ?? cartCount;

    return (
        <>
            {title ? <Head title={title + ' - ' + storeName} /> : null}
            <div className="min-h-screen bg-[#f3f4f5] text-[#222]">
                <StorefrontHeader storeName={storeName} currency={currency} logoUrl={effectiveLogoUrl} cartCount={effectiveCartCount} categories={storefrontCategories?.length ? storefrontCategories : pageCategories} />

                <StorefrontBreadcrumb />
                {children}

                <StorefrontFooter storeName={storeName} />
            </div>
        </>
    );
}
