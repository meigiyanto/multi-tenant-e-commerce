import { Head, Link, router } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { Heart, Trash2 } from 'lucide-react';
type Product = {
    id: number;
    name: string;
    slug: string;
    price: string;
    image_url: string | null;
    category: string | null;
};
export default function Wishlist({ store, products }: { store: { name: string; currency: string }; products: Product[] }) {
    const money = (v: string) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: store.currency,
            maximumFractionDigits: 0,
        }).format(Number(v));
    return (
        <>
            <Head title={'Wishlist - ' + store.name} />
            <StorefrontShell storeName={store.name} currency={store.currency}>
                <main className="mx-auto max-w-[1200px] px-4 py-10">
                    <div className="mb-7 flex items-center gap-3">
                        <Heart className="h-6 w-6" />
                        <h1 className="text-2xl font-bold">My Wishlist</h1>
                    </div>
                    {products.length ? (
                        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                            {products.map((p) => (
                                <article key={p.id} className="border bg-white p-3">
                                    <Link href={'/products/' + p.slug}>
                                        {p.image_url ? <img src={p.image_url} alt={p.name} className="aspect-[4/5] w-full object-cover" /> : <div className="aspect-[4/5] bg-slate-100" />}
                                        <h2 className="mt-3 text-sm font-semibold">{p.name}</h2>
                                    </Link>
                                    <p className="mt-1 text-sm">{money(p.price)}</p>
                                    <button
                                        onClick={() =>
                                            router.delete('/account/wishlist/' + p.id, {
                                                preserveScroll: true,
                                            })
                                        }
                                        className="mt-3 flex items-center gap-2 text-xs text-rose-600">
                                        <Trash2 className="h-4 w-4" />
                                        Remove
                                    </button>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <div className="border border-dashed p-12 text-center">
                            <p className="text-slate-600">Your wishlist is empty.</p>
                            <Link href="/shop" className="mt-4 inline-block font-semibold underline">
                                Explore products
                            </Link>
                        </div>
                    )}
                </main>
            </StorefrontShell>
        </>
    );
}
