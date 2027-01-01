import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, ClipboardList, GitCompare, Headphones, Heart, LogOut, Search, Store, UserRound } from 'lucide-react';
import { useState } from 'react';
import StorefrontCartLink from '@/components/storefront/storefront-cart-link';
import { useStorefrontPath } from '@/lib/storefront-path';

type Category = { id: number; name: string; slug: string };

type Props = {
    storeName: string;
    currency?: string;
    logoUrl?: string | null;
    cartCount?: number;
    wishlistCount?: number;
    categories?: Category[];
    navigation?: { label: string; url: string }[];
};

export default function StorefrontHeader({ storeName, currency = 'IDR', logoUrl, cartCount = 0, wishlistCount = 0, categories = [], navigation = [] }: Props) {
    const { auth, storefrontHeader } = usePage<{
        auth?: {
            user?: { name: string; email: string } | null;
            isPlatformAdmin?: boolean;
        };
        storefrontHeader?: {
            logo_url?: string | null;
            cart_count?: number;
            wishlist_count?: number;
        } | null;
    }>().props;

    const effectiveLogoUrl = logoUrl ?? storefrontHeader?.logo_url ?? null;
    const effectiveCartCount = storefrontHeader?.cart_count ?? cartCount;
    const effectiveWishlistCount = storefrontHeader?.wishlist_count ?? wishlistCount ?? 0;
    const user = auth?.user ?? null;
    const { path, isPathDemo } = useStorefrontPath();
    const [accountMenuOpen, setAccountMenuOpen] = useState(false);
    const [departmentMenuOpen, setDepartmentMenuOpen] = useState(false);

    return (
        <header className="sticky top-0 z-30 border-b border-[#e5e5e5] bg-white shadow-[0_1px_3px_rgba(0,0,0,0.04)]">
            <div className="hidden bg-[#f5f5f5] text-[11px] text-[#666] sm:block">
                <div className="mx-auto flex max-w-[1320px] items-center justify-between px-4 py-2">
                    <span>Welcome to {storeName} — discover great products and everyday deals.</span>
                    <div className="flex items-center gap-5">
                        <span>Customer service</span>
                        {isPathDemo ? <span>Demo katalog</span> : <Link href="/account/orders">Track your order</Link>}
                        <span>{currency}</span>
                    </div>
                </div>
            </div>

            <div className="mx-auto grid max-w-[1320px] grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-4 px-4 py-5 sm:px-6 lg:gap-8">
                <Link href={path('/')} className="flex min-w-0 items-center gap-2.5">
                    {effectiveLogoUrl ? (
                        <img src={effectiveLogoUrl} alt={storeName + ' logo'} className="h-12 w-12 object-contain" />
                    ) : (
                        <span className="flex h-12 w-12 items-center justify-center bg-[#222] text-lg font-black text-[#fcb800]">
                            <Store className="h-5 w-5" />
                        </span>
                    )}
                    <span className="max-w-36 truncate text-lg font-extrabold tracking-tight text-[#222] sm:max-w-48 sm:text-2xl">{storeName}</span>
                </Link>

                <form action={path('/shop')} method="get" className="hidden h-12 min-w-0 overflow-hidden border-2 border-[#fcb800] bg-white md:flex">
                    <select aria-label="Search category" name="category" className="w-36 border-r border-[#e5e5e5] bg-[#f7f7f7] px-3 text-xs text-[#555] outline-none">
                        <option value="">All categories</option>
                        {categories.map((item) => (
                            <option key={item.id} value={item.slug}>
                                {item.name}
                            </option>
                        ))}
                    </select>

                    <input name="q" placeholder="I'm shopping for..." className="min-w-0 flex-1 px-4 text-sm outline-none" />

                    <button type="submit" aria-label="Search" className="flex w-14 items-center justify-center bg-[#fcb800] text-[#222]">
                        <Search className="h-4 w-4" />
                    </button>
                </form>

                <div className="flex items-center justify-end gap-2 sm:gap-4">
                    {isPathDemo ? (
                        <span className="border border-[#e5e5e5] px-3 py-2 text-xs font-semibold text-[#555]">Demo katalog — belanja di subdomain toko</span>
                    ) : user ? (
                        <div className="relative">
                            <button type="button" aria-haspopup="menu" aria-expanded={accountMenuOpen} onClick={() => setAccountMenuOpen((open) => !open)} className="flex h-10 items-center gap-2 text-[#333]">
                                <UserRound className="h-6 w-6" />
                                <span className="hidden max-w-28 text-left text-xs leading-4 lg:block">
                                    Hello, {user.name.split(' ')[0]}
                                    <br />
                                    <b>My Account</b>
                                </span>
                            </button>
                            {accountMenuOpen ? (
                                <div role="menu" className="absolute right-0 top-12 z-40 w-56 border border-[#e5e5e5] bg-white p-2 shadow-lg">
                                    <div className="border-b border-black/5 px-3 py-2">
                                        <p className="truncate text-sm font-semibold">{user.name}</p>
                                        <p className="truncate text-xs text-slate-500">{user.email}</p>
                                    </div>
                                    {auth?.isPlatformAdmin ? (
                                        <Link href="/platform/admin/teams" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">
                                            Platform management
                                        </Link>
                                    ) : (
                                        <>
                                            <Link href="/account" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">
                                                <UserRound className="h-4 w-4" />
                                                My account
                                            </Link>
                                            <Link href="/account/orders" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">
                                                <ClipboardList className="h-4 w-4" />
                                                My orders
                                            </Link>
                                        </>
                                    )}
                                    
                                    {/*<button type="button" onClick={() => router.post('/account/logout')} className="flex w-full items-center gap-2 px-3 py-2.5 text-left text-sm text-rose-700 hover:bg-rose-50">
                                        <LogOut className="h-4 w-4" />
                                        Log out
                                    </button>*/}
                                </div>
                            ) : null}
                        </div>
                    ) : (
                        <div className="flex items-center gap-2">
                            <Link href="/account/login" className="hidden text-xs font-semibold text-[#333] sm:block">
                                Sign in
                            </Link>

                            <Link href="/account/register" className="hidden border border-[#e5e5e5] px-3 py-2 text-xs font-semibold text-[#333] sm:block">
                                Register
                            </Link>

                            <Link href="/account/login" aria-label="Sign in" className="flex h-10 w-10 items-center justify-center sm:hidden">
                                <UserRound className="h-5 w-5" />
                            </Link>
                        </div>
                    )}

                    {!isPathDemo && (
                    <Link
                        href={user ? '/account/wishlist' : '/account/login'}
                        aria-label={'Wishlist, ' + effectiveWishlistCount + ' items'}
                        title="Wishlist"
                        className="relative flex h-10 w-9 items-center justify-center text-[#333]">
                        <Heart className="h-5 w-5" />
                        {effectiveWishlistCount > 0 ? (
                            <span className="absolute right-0 top-0 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#fcb800] px-1 text-[10px] font-bold text-[#222]">{effectiveWishlistCount}</span>
                        ) : null}
                    </Link>
                    )}
                    {!isPathDemo && <StorefrontCartLink count={effectiveCartCount} />}
                </div>
            </div>

            <form action={path('/shop')} method="get" className="flex border-t border-[#eee] bg-white px-4 py-3 md:hidden">
                <input name="q" placeholder="I'm shopping for..." aria-label="Search products" className="min-w-0 flex-1 border border-[#ddd] px-3 py-2.5 text-sm outline-none focus:border-[#fcb800]" />
                <button type="submit" aria-label="Search" className="flex w-12 items-center justify-center bg-[#fcb800] text-[#222]">
                    <Search className="h-4 w-4" />
                </button>
            </form>

            <nav aria-label="Store navigation" className="hidden bg-[#222] md:block">
                <div className="mx-auto flex max-w-[1320px] flex-wrap items-center gap-x-7 gap-y-3 overflow-visible px-4 py-3.5 text-xs font-bold uppercase tracking-wide text-white sm:px-6">
                    <div className="relative" onMouseEnter={() => setDepartmentMenuOpen(true)} onMouseLeave={() => setDepartmentMenuOpen(false)}>
                        <button type="button" aria-haspopup="true" aria-expanded={departmentMenuOpen} onClick={() => setDepartmentMenuOpen((open) => !open)} className="whitespace-nowrap border-r border-white/20 pr-6">
                            Shop by Department
                        </button>
                        
                        {departmentMenuOpen ? (
                            <div className="absolute left-0 top-full z-50 max-h-[70vh] w-[min(760px,90vw)] overflow-y-auto border border-[#e5e5e5] bg-white p-4 text-[#333] normal-case shadow-xl sm:p-5">
                                <div className="mb-3 flex items-center justify-between border-b border-[#eee] pb-3">
                                    <h2 className="text-xs font-extrabold uppercase tracking-wider">Shop all departments</h2>
                                    <span className="text-[10px] font-medium text-[#888]">{categories.length} categories</span>
                                </div>
                                {categories.length ? (
                                    <div className="grid grid-cols-2 gap-x-5 gap-y-1 sm:grid-cols-3">
                                        {categories.map((category) => (
                                            <Link
                                                key={category.id}
                                                href={path('/shop?category=' + encodeURIComponent(category.slug))}
                                                onClick={() => setDepartmentMenuOpen(false)}
                                                className="flex items-center justify-between gap-2 px-2 py-2.5 text-xs font-semibold text-[#555] transition hover:bg-[#fff8e6] hover:text-[#222]">
                                                <span>{category.name}</span>
                                                <span aria-hidden="true" className="text-[#aaa]">
                                                    <ChevronRight className="h-4 w-4" />
                                                </span>
                                            </Link>
                                        ))}
                                    </div>
                                ) : (
                                    <Link href={path('/shop')} onClick={() => setDepartmentMenuOpen(false)} className="inline-flex py-3 text-xs font-semibold text-[#555] hover:text-[#222]">
                                        Browse all products
                                    </Link>
                                )}
                            </div>
                        ) : null}
                    </div>

                    <Link href={path('/')} className="whitespace-nowrap">
                        Home
                    </Link>
                    <Link href={path('/shop')} className="whitespace-nowrap">
                        Shop
                    </Link>
                    {!isPathDemo && (
                        <>
                            <Link href="/compare" className="whitespace-nowrap">
                                Compare
                            </Link>
                            <Link href="/account" className="whitespace-nowrap">
                                My Account
                            </Link>
                        </>
                    )}

                    {navigation.map((item, index) => (
                        <a key={index} href={item.url} className="whitespace-nowrap">
                            {item.label}
                        </a>
                    ))}
                    <span className="ml-auto flex items-center gap-2 whitespace-nowrap">
                        <Headphones className="h-4 w-4" />
                        Support
                    </span>
                </div>
            </nav>
        </header>
    );
}
