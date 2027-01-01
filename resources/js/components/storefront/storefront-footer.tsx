import { Link } from '@inertiajs/react';
import { useStorefrontPath } from '@/lib/storefront-path';
type Props = { storeName: string };
export default function StorefrontFooter({ storeName }: Props) {
    const { path, isPathDemo } = useStorefrontPath();
    return (
        <footer className="mt-12 bg-[#222] text-white">
            <div className="mx-auto grid max-w-[1280px] gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <h2 className="text-xl font-extrabold">{storeName}</h2>
                    <p className="mt-3 max-w-xs text-sm leading-6 text-white/60">Shop your favorite products with a simple and secure shopping experience.</p>
                </div>
                <div>
                    <h3 className="text-sm font-bold uppercase tracking-wide">Customer service</h3>
                    <div className="mt-4 grid gap-2 text-sm text-white/65">
                        {isPathDemo ? (
                            <span>Demo katalog — belanja di subdomain toko</span>
                        ) : (
                            <>
                                <Link href="/account/orders">Order tracking</Link>
                                <Link href="/account">My account</Link>
                                <Link href="/cart">Shopping cart</Link>
                            </>
                        )}
                    </div>
                </div>
                <div>
                    <h3 className="text-sm font-bold uppercase tracking-wide">Information</h3>
                    <div className="mt-4 grid gap-2 text-sm text-white/65">
                        <Link href={path('/')}>About {storeName}</Link>
                        <Link href={path('/')}>Privacy policy</Link>
                        <Link href={path('/')}>Terms & conditions</Link>
                    </div>
                </div>
                <div>
                    <h3 className="text-sm font-bold uppercase tracking-wide">Need help?</h3>
                    <p className="mt-4 text-sm leading-6 text-white/65">Contact the store team for product, order, and delivery assistance.</p>
                </div>
            </div>
            <div className="border-t border-white/10 py-4 text-center text-xs text-white/50">
                © {new Date().getFullYear()} {storeName}. All rights reserved.
            </div>
        </footer>
    );
}
