import { Head, Link, router } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { X } from 'lucide-react';
type Product = {
    id: number;
    name: string;
    slug: string;
    price: string;
    description: string | null;
    category: string | null;
    image_url: string | null;
};
export default function Compare({ store, products }: { store: { name: string; currency: string }; products: Product[] }) {
    const money = (v: string) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: store.currency,
            maximumFractionDigits: 0,
        }).format(Number(v));
    const rows: [string, (p: Product) => string][] = [
        ['Price', (p) => money(p.price)],
        ['Category', (p) => p.category || '—'],
        ['Description', (p) => p.description || '—'],
    ];
    return (
        <>
            <Head title={'Compare Products - ' + store.name} />
            <StorefrontShell storeName={store.name} currency={store.currency}>
                <main className="mx-auto max-w-[1200px] px-4 py-10">
                    <h1 className="mb-7 text-2xl font-bold">Compare Products</h1>
                    {products.length ? (
                        <div className="overflow-x-auto border bg-white">
                            <table className="w-full min-w-[600px] table-fixed text-left text-sm">
                                <thead>
                                    <tr>
                                        <th className="w-36 p-4">Product</th>
                                        {products.map((p) => (
                                            <th key={p.id} className="p-4 align-top">
                                                <button
                                                    onClick={() =>
                                                        router.delete('/compare/' + p.id, {
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                    className="mb-2 flex items-center gap-1 text-xs text-rose-600">
                                                    <X className="h-3 w-3" />
                                                    Remove
                                                </button>
                                                <Link href={'/products/' + p.slug}>
                                                    {p.image_url ? <img src={p.image_url} alt={p.name} className="mb-3 aspect-square w-full object-cover" /> : null}
                                                    <span className="font-semibold">{p.name}</span>
                                                </Link>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map(([label, value]) => (
                                        <tr key={label} className="border-t">
                                            <th className="bg-slate-50 p-4">{label}</th>
                                            {products.map((p) => (
                                                <td key={p.id} className="p-4 align-top">
                                                    {value(p)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="border border-dashed p-12 text-center text-slate-600">
                            No products selected for comparison yet.
                            <p className="mt-2">
                                <Link href="/shop" className="font-semibold underline">
                                    Browse products
                                </Link>
                            </p>
                        </div>
                    )}
                </main>
            </StorefrontShell>
        </>
    );
}
