import { Head, Link, router, usePage } from '@inertiajs/react';
import { ClipboardList, Headphones, Heart, LogOut, Search, ShoppingBag, Store, UserRound } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

type Props = {
    children: ReactNode;
    storeName: string;
    currency?: string;
    cartCount?: number;
    logoUrl?: string | null;
    title?: string;
};

export default function StorefrontShell({ children, storeName = 'Store', currency = 'IDR', cartCount = 0, logoUrl, title }: Props) {
    const { auth, storefrontHeader } = usePage<{
        auth?: { user?: { name: string; email: string } | null; isPlatformAdmin?: boolean };
        storefrontHeader?: { logo_url?: string | null; cart_count?: number } | null;
    }>().props;
    const effectiveLogoUrl = logoUrl ?? storefrontHeader?.logo_url ?? null;
    const effectiveCartCount = storefrontHeader?.cart_count ?? cartCount;
    const user = auth?.user ?? null;
    const [accountMenuOpen, setAccountMenuOpen] = useState(false);

    return <>
        {title ? <Head title={title + ' - ' + storeName} /> : null}
        <div className="min-h-screen bg-[#f3f4f5] text-[#222]">
            <header className="sticky top-0 z-30 border-b border-[#e5e5e5] bg-white shadow-[0_1px_3px_rgba(0,0,0,0.04)]">
                <div className="hidden bg-[#f5f5f5] text-[11px] text-[#666] sm:block">
                    <div className="mx-auto flex max-w-[1320px] items-center justify-between px-4 py-2">
                        <span>Welcome to {storeName} — discover great products and everyday deals.</span>
                        <div className="flex items-center gap-5">
                            <span>Customer service</span>
                            <Link href="/account/orders" className="whitespace-nowrap">Track your order</Link>
                            <span>{currency}</span>
                        </div>
                    </div>
                </div>
                
                <div className="mx-auto grid max-w-[1320px] grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-4 px-4 py-5 sm:px-6 lg:gap-8">
                    
                    <Link href="/" className="flex min-w-0 items-center gap-2.5">{effectiveLogoUrl ? <img src={effectiveLogoUrl} alt={storeName + ' logo'} className="h-12 w-12 object-contain" /> : <span className="flex h-12 w-12 items-center justify-center bg-[#222] text-lg font-black text-[#fcb800]"><Store className="h-5 w-5" /></span>}
                        <span className="max-w-36 truncate text-lg font-extrabold tracking-tight text-[#222] sm:max-w-48 sm:text-2xl">{storeName}</span>
                    </Link>
                    
                    <form action="/shop" method="get" className="hidden h-12 min-w-0 overflow-hidden border-2 border-[#fcb800] bg-white md:flex">
                        <select aria-label="Search category" name="category" className="w-36 border-r border-[#e5e5e5] bg-[#f7f7f7] px-3 text-xs text-[#555] outline-none">
                            <option value="">All categories</option>
                        </select>
                        <input name="q" placeholder="I'm shopping for..." className="min-w-0 flex-1 px-4 text-sm outline-none" />
                        <button type="submit" aria-label="Search" className="flex w-14 items-center justify-center bg-[#fcb800] text-[#222] hover:bg-[#edaa00]">
                            <Search className="h-4 w-4" />
                        </button>
                    </form>
                    <div className="flex items-center justify-end gap-2 sm:gap-4">
                        {user ? <div className="relative">
                            <button type="button" aria-haspopup="menu" aria-expanded={accountMenuOpen} onClick={() => setAccountMenuOpen((open) => !open)} className="flex h-10 cursor-pointer items-center gap-2 text-[#333]">
                                <UserRound className="h-6 w-6" />
                                <span className="hidden max-w-28 text-left text-xs leading-4 lg:block">Hello, {user.name.split(' ')[0]}<br/><b>My Account</b></span>
                            </button>
                            
                            {accountMenuOpen ? <div role="menu" className="absolute right-0 top-12 z-40 w-56 border border-[#e5e5e5] bg-white p-2 shadow-lg">
                                <div className="border-b border-black/5 px-3 py-2"><p className="truncate text-sm font-semibold">{user.name}</p><p className="truncate text-xs text-slate-500">{user.email}</p></div>
                                {auth?.isPlatformAdmin ? <Link href="/platform/admin/teams" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">Platform management</Link> : <>
                                    <Link href="/account" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50"><UserRound className="h-4 w-4" />My account</Link>
                                    <Link href="/account/orders" onClick={() => setAccountMenuOpen(false)} className="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50"><ClipboardList className="h-4 w-4" />My orders</Link>
                                </>}
                                <button type="button" onClick={() => router.post('/account/logout')} className="flex w-full items-center gap-2 px-3 py-2.5 text-left text-sm text-rose-700 hover:bg-rose-50"><LogOut className="h-4 w-4" />Log out</button>
                            </div> : null}
                        </div> : <div className="flex items-center gap-2">
                            <Link href="/account/login" className="hidden text-xs font-semibold text-[#333] sm:block">Sign in</Link>
                            <Link href="/account/register" className="hidden border border-[#e5e5e5] px-3 py-2 text-xs font-semibold text-[#333] sm:block">Register</Link>
                            <Link href="/account/login" aria-label="Sign in" className="flex h-10 w-10 items-center justify-center sm:hidden">
                                <UserRound className="h-5 w-5" />
                            </Link>
                        </div>}
                        <Link href="/account/orders" aria-label="Wishlist" className="hidden h-10 w-10 items-center justify-center text-[#333] sm:flex">
                            <Heart className="h-5 w-5" />
                        </Link>
                        <Link href="/cart" aria-label={'Shopping cart, ' + effectiveCartCount + ' items'} className="relative flex h-10 items-center gap-2 text-[#333]">
                            <ShoppingBag className="h-6 w-6" />
                            <span className="hidden text-xs leading-4 lg:block">Your Cart<br /><b>{effectiveCartCount} item(s)</b></span>
                            {effectiveCartCount > 0 ? <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#fcb800] px-1 text-[10px] font-bold text-[#222]">{effectiveCartCount}</span> : null}
                        </Link>
                    </div>
                </div>
                <form action="/shop" method="get" className="flex border-t border-[#eee] bg-white px-4 py-3 md:hidden">
                    <input name="q" placeholder="I'm shopping for..." aria-label="Search products" className="min-w-0 flex-1 border border-[#ddd] px-3 py-2.5 text-sm outline-none focus:border-[#fcb800]" />
                    <button type="submit" aria-label="Search" className="flex w-12 items-center justify-center bg-[#fcb800] text-[#222]"><Search className="h-4 w-4" /></button>
                </form>
                <nav aria-label="Store navigation" className="hidden bg-[#222] md:block">
                    <div className="mx-auto flex max-w-[1320px] items-center gap-7 overflow-x-auto px-4 py-3.5 text-xs font-bold uppercase tracking-wide text-white sm:px-6">
                        <Link href="/shop" className="whitespace-nowrap border-r border-white/20 pr-6">☰ Shop by Department</Link>
                        <Link href="/" className="whitespace-nowrap">Home</Link>
                        <Link href="/shop" className="whitespace-nowrap">Shop</Link>
                        <Link href="/account" className="whitespace-nowrap">My Account</Link>
                        <span className="ml-auto flex items-center gap-2 whitespace-nowrap"><Headphones className="h-4 w-4" />Support</span>
                    </div>
                </nav>
            </header>
            
            {children}
            
            <footer className="mt-12 bg-[#222] text-white">
                <div className="mx-auto grid max-w-[1280px] gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <h2 className="text-xl font-extrabold">{storeName}</h2>
                        <p className="mt-3 max-w-xs text-sm leading-6 text-white/60">Shop your favorite products with a simple and secure shopping experience.</p>
                    </div>
                    <div>
                        <h3 className="text-sm font-bold uppercase tracking-wide">Customer service</h3>
                        <div className="mt-4 grid gap-2 text-sm text-white/65">
                            <Link href="/account/orders">Order tracking</Link>
                            <Link href="/account">My account</Link>
                            <Link href="/cart">Shopping cart</Link></div>
                        </div>
                    <div>
                        <h3 className="text-sm font-bold uppercase tracking-wide">Information</h3>
                        <div className="mt-4 grid gap-2 text-sm text-white/65">
                            <Link href="/">About {storeName}</Link>
                            <Link href="/">Privacy policy</Link>
                            <Link href="/">Terms & conditions</Link>
                        </div>
                    </div>
                    <div>
                        <h3 className="text-sm font-bold uppercase tracking-wide">Need help?</h3>
                        <p className="mt-4 text-sm leading-6 text-white/65">Contact the store team for product, order, and delivery assistance.</p>
                    </div>
                </div>
                <div className="border-t border-white/10 py-4 text-center text-xs text-white/50">© {new Date().getFullYear()} {storeName}. All rights reserved.</div>
            </footer>
        </div>
    </>;
}
