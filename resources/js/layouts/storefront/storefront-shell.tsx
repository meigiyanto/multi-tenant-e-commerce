import { Head, Link, router } from '@inertiajs/react';
import { Headphones, Heart, LogOut, Search, ShoppingCart, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    children: ReactNode;
    storeName: string;
    currency?: string;
    cartCount?: number;
    logoUrl?: string | null;
    showLogout?: boolean;
    title?: string;
};

export default function StorefrontShell({ children, storeName = 'Store', currency = 'IDR', cartCount = 0, logoUrl, showLogout = false, title }: Props) {
    return <>
        {title ? <Head title={title + ' - ' + storeName} /> : null}
        <div className="min-h-screen bg-[#f5f5f5] text-[#333]">
            
            <div className="hidden bg-[#f5f5f5] text-[11px] text-[#666] sm:block">
                <div className="mx-auto flex max-w-[1320px] items-center justify-between px-4 py-2">
                    <span>Welcome to {storeName} — discover great products and everyday deals.</span>
                    <div className="flex items-center gap-5">
                        <span>Customer service</span>
                        <span>Track your order</span>
                        <span>{currency}</span>
                    </div>
                </div>
            </div>
            
            <header className="border-b border-[#e5e5e5] bg-white shadow-[0_1px_3px_rgba(0,0,0,0.04)]">
                <div className="mx-auto grid max-w-[1320px] grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-5 px-4 py-5 lg:gap-9">
                   
                    <Link href="/" className="flex min-w-0 items-center gap-2.5">
                        {logoUrl ? <img src={logoUrl} alt={storeName} className="h-12 w-12 object-contain p-1" /> : <span className="flex h-12 w-12 items-center justify-center bg-[#222] text-lg font-black text-[#fcb800]">{storeName.slice(0, 1).toUpperCase()}</span>}
                        <span className="max-w-36 truncate text-lg font-extrabold tracking-tight text-[#222] sm:max-w-48 sm:text-2xl">{storeName}</span>
                    </Link>
                    
                    <form action="/" method="get" className="hidden h-12 min-w-0 overflow-hidden border-2 border-[#fcb800] bg-white md:flex">
                        <select aria-label="Search category" name="category" className="w-36 border-r border-[#e5e5e5] bg-[#f7f7f7] px-3 text-xs text-[#555] outline-none"><option value="">All categories</option></select>
                        <input name="q" placeholder="I'm shopping for..." className="min-w-0 flex-1 px-4 text-sm outline-none" />
                        <button type="submit" aria-label="Search" className="flex w-14 items-center justify-center bg-[#fcb800] text-[#222] hover:bg-[#edaa00]"><Search className="h-4 w-4" /></button>
                    </form>
                    
                    <div className="flex items-center justify-end gap-2 sm:gap-4">
                        <Link href="/account" className="hidden items-center gap-2 text-[#222] sm:flex"><UserRound className="h-6 w-6" /><span className="hidden text-xs leading-4 lg:block">Hello, sign in<br/><b>My Account</b></span></Link>
                        <Link href="/account" aria-label="My account" className="flex h-10 w-10 items-center justify-center text-[#222] sm:hidden"><UserRound className="h-5 w-5" /></Link>
                        <Link href="/account/orders" aria-label="Wishlist" className="hidden h-10 w-10 items-center justify-center text-[#222] sm:flex"><Heart className="h-5 w-5" /></Link>
                        {showLogout ? <button type="button" aria-label="Log out" onClick={() => router.post('/account/logout')} className="flex h-10 w-10 items-center justify-center text-[#222] sm:h-auto sm:w-auto sm:gap-1"><LogOut className="h-4 w-4" /><span className="hidden sm:inline">Log out</span></button> : null}
                        <Link href="/cart" className="relative flex h-10 items-center gap-2 text-[#222]" aria-label={'Shopping cart, ' + cartCount + ' items'}>
                            <ShoppingCart className="h-6 w-6" /><span className="hidden text-xs leading-4 lg:block">Your Cart<br/><b>{cartCount} item(s)</b></span>
                            {cartCount > 0 ? <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-white px-1 text-[10px] font-bold text-[#222]">{cartCount}</span> : null}
                        </Link>
                    </div>
                </div>
                
                <div className="border-t border-[#e5e5e5] bg-[#222]">
                    {/*<nav aria-label="Main navigation" className="mx-auto flex max-w-[1320px] items-center gap-7 overflow-x-auto px-4 py-3.5 text-xs font-bold uppercase tracking-wide text-white">*/}
                    <nav aria-label="Main navigation" className="hidden bg-[#222] md:block">
                        <Link href="/#collection" className="whitespace-nowrap border-r border-white/15 pr-6">☰ Shop by Department</Link>
                        <Link href="/" className="whitespace-nowrap">Home</Link>
                        <Link href="/#collection" className="whitespace-nowrap">Shop</Link>
                        <Link href="/account/orders" className="whitespace-nowrap">My Orders</Link>
                        <Link href="/account" className="whitespace-nowrap">My Account</Link>
                        <span className="ml-auto hidden items-center gap-2 whitespace-nowrap lg:flex">
                            <Headphones className="h-4 w-4" /> Support
                        </span>
                    </nav>
                </div>
                
            </header>
            
            {children}
            
            <footer className="mt-12 bg-[#222] text-white">
                <div className="mx-auto grid max-w-[1280px] gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
                    <div><h2 className="text-xl font-extrabold">{storeName}</h2><p className="mt-3 max-w-xs text-sm leading-6 text-white/60">Shop your favorite products with a simple and secure shopping experience.</p></div>
                    <div><h3 className="text-sm font-bold uppercase tracking-wide">Customer service</h3><div className="mt-4 grid gap-2 text-sm text-white/65"><Link href="/account/orders">Order tracking</Link><Link href="/account">My account</Link><Link href="/cart">Shopping cart</Link></div></div>
                    <div><h3 className="text-sm font-bold uppercase tracking-wide">Information</h3><div className="mt-4 grid gap-2 text-sm text-white/65"><Link href="/">About {storeName}</Link><Link href="/">Privacy policy</Link><Link href="/">Terms & conditions</Link></div></div>
                    <div><h3 className="text-sm font-bold uppercase tracking-wide">Need help?</h3><p className="mt-4 text-sm leading-6 text-white/65">Contact the store team for product, order, and delivery assistance.</p></div>
                </div>
                <div className="border-t border-white/10 py-4 text-center text-xs text-white/50">© {new Date().getFullYear()} {storeName}. All rights reserved.</div>
            </footer>
        </div>
    </>;
}
