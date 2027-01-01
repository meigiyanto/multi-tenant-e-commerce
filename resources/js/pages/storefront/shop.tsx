import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Filter, LayoutGrid, List, Package, Search, SlidersHorizontal, Heart, GitCompare } from 'lucide-react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { useStorefrontPath } from '@/lib/storefront-path';

type Category = {
    id: number;
    name: string;
    slug: string;
    products_count: number;
};
type Product = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    category: string | null;
    price: string;
    compare_at_price: string | null;
    image_url: string | null;
    in_stock: boolean;
    rating: number;
    reviews_count: number;
    is_wishlisted: boolean;
};
type Filters = {
    q: string;
    category: string;
    min_price: string;
    max_price: string;
    availability: string;
    sort: string;
    per_page: string;
};
type Pagination = {
    data: Product[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};
type Props = {
    store: {
        name: string;
        currency: string;
        logo_url: string | null;
        primary_color: string;
        accent_color: string;
    };
    categories: Category[];
    products: Pagination;
    filters: Filters;
    cart_count: number;
};

export default function Shop({ store, categories, products, filters, cart_count }: Props) {
    const { path, isPathDemo } = useStorefrontPath();
    const { auth } = usePage<{ auth?: { user?: { id: number } | null } }>().props;
    const [values, setValues] = useState(filters);
    const [viewMode, setViewMode] = useState<'grid' | 'list'>('grid');
    useEffect(() => setValues(filters), [filters]);
    const money = (value: string | number) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: store.currency,
            maximumFractionDigits: 0,
        }).format(Number(value));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(path('/shop'), values, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };
    const clear = () => router.get(path('/shop'), {}, { preserveState: true, preserveScroll: true });
    const update = (key: keyof Filters, value: string) => setValues((current) => ({ ...current, [key]: value }));

    return (
        <>
            <Head title={'Shop - ' + store.name} />
            <StorefrontShell storeName={store.name} currency={store.currency} logoUrl={store.logo_url} cartCount={cart_count}>
                <main className="mx-auto max-w-[1320px] px-4 py-5 pb-16 sm:px-6">
                    <div className="mb-6 border-b border-[#e5e5e5] pb-3 my-5">
                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Discover our collection</p>
                        <h1 className="mt-1 text-2xl font-extrabold uppercase tracking-tight sm:text-3xl">Shop</h1>
                        <p className="mt-2 text-sm text-slate-500">Browse and find the products you are looking for.</p>
                    </div>
                    <div className="grid items-start gap-6 lg:grid-cols-[320px_minmax(0,1fr)]">
                        <aside className="border border-[#e8e8e8] bg-white sm:p-5">
                            <div className="mb-4 flex items-center justify-between">
                                <h2 className="flex items-center gap-2 text-sm font-extrabold uppercase">
                                    <Filter className="h-4 w-4" />
                                    Filters
                                </h2>
                                <button type="button" onClick={clear} className="text-xs font-semibold text-slate-500 underline">
                                    Clear all
                                </button>
                            </div>
                            <form onSubmit={submit} className="grid gap-5">
                                <label className="grid gap-2 text-xs font-bold text-[#444]">
                                    Search products
                                    <div className="flex border border-[#ddd]">
                                        <input value={values.q} onChange={(e) => update('q', e.target.value)} placeholder="Product name..." className="min-w-0 flex-1 px-3 py-2.5 text-sm font-normal outline-none" />
                                        <Search className="mr-3 h-4 w-4 self-center text-slate-400" />
                                    </div>
                                </label>
                                <fieldset className="grid gap-2">
                                    <legend className="mb-1 text-xs font-bold text-[#444]">Categories</legend>
                                    <label className="flex items-center gap-2 text-sm text-slate-600">
                                        <input type="radio" name="category" checked={!values.category} onChange={() => update('category', '')} />
                                        All categories
                                    </label>
                                    {categories.map((category) => (
                                        <label key={category.id} className="flex items-center justify-between gap-2 text-sm text-slate-600">
                                            <span className="flex min-w-0 items-center gap-2">
                                                <input type="radio" name="category" checked={values.category === category.slug} onChange={() => update('category', category.slug)} />
                                                <span className="truncate">{category.name}</span>
                                            </span>
                                            <span className="text-xs text-slate-400">{category.products_count}</span>
                                        </label>
                                    ))}
                                </fieldset>
                                <fieldset className="grid grid-cols-2 gap-2">
                                    <legend className="mb-2 text-xs font-bold text-[#444]">Price range</legend>
                                    <input
                                        type="number"
                                        min="0"
                                        value={values.min_price}
                                        onChange={(e) => update('min_price', e.target.value)}
                                        placeholder="Min"
                                        className="w-full border border-[#ddd] px-3 py-2.5 text-sm outline-none"
                                    />
                                    <input
                                        type="number"
                                        min="0"
                                        value={values.max_price}
                                        onChange={(e) => update('max_price', e.target.value)}
                                        placeholder="Max"
                                        className="w-full border border-[#ddd] px-3 py-2.5 text-sm outline-none"
                                    />
                                </fieldset>
                                <label className="flex items-center gap-2 text-sm text-slate-600">
                                    <input type="checkbox" checked={values.availability === 'in_stock'} onChange={(e) => update('availability', e.target.checked ? 'in_stock' : '')} />
                                    In-stock products only
                                </label>
                                <button type="submit" className="flex items-center justify-center gap-2 bg-[#222] px-4 py-3 text-xs font-bold uppercase tracking-wide text-white hover:bg-[#444]">
                                    <SlidersHorizontal className="h-4 w-4" />
                                    Apply filters
                                </button>
                            </form>
                        </aside>
                        <section className="min-w-0">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 border border-[#e8e8e8] bg-white px-4 py-3">
                                <p className="text-sm text-slate-500">
                                    Showing{' '}
                                    <b className="text-[#222]">
                                        {products.from ?? 0} – {products.to ?? 0}
                                    </b>{' '}
                                    of <b className="text-[#222]">{products.total}</b> products
                                </p>
                                <div className="flex items-center gap-1 rounded border border-[#ddd] p-1" role="group" aria-label="Product view">
                                    <button
                                        type="button"
                                        onClick={() => setViewMode('grid')}
                                        aria-label="Grid view"
                                        aria-pressed={viewMode === 'grid'}
                                        className={`flex h-8 w-8 items-center justify-center rounded ${viewMode === 'grid' ? 'bg-[#222] text-white' : 'text-slate-500 hover:bg-slate-100'}`}>
                                        <LayoutGrid className="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setViewMode('list')}
                                        aria-label="List view"
                                        aria-pressed={viewMode === 'list'}
                                        className={`flex h-8 w-8 items-center justify-center rounded ${viewMode === 'list' ? 'bg-[#222] text-white' : 'text-slate-500 hover:bg-slate-100'}`}>
                                        <List className="h-4 w-4" />
                                    </button>
                                </div>
                                <label className="flex items-center gap-2 text-xs text-slate-500">
                                    Sort by
                                    <select
                                        value={values.sort}
                                        onChange={(e) =>
                                            router.get(
                                                path('/shop'),
                                                {
                                                    ...values,
                                                    sort: e.target.value,
                                                },
                                                {
                                                    preserveScroll: true,
                                                    replace: true,
                                                },
                                            )
                                        }
                                        className="border border-[#ddd] bg-white px-2 py-2 text-xs text-[#333]">
                                        <option value="latest">Newest</option>
                                        <option value="oldest">Oldest</option>
                                        <option value="price_asc">Price: low to high</option>
                                        <option value="price_desc">Price: high to low</option>
                                        <option value="name_asc">Name: A–Z</option>
                                        <option value="name_desc">Name: Z–A</option>
                                    </select>
                                </label>
                                <label className="flex items-center gap-2 text-xs text-slate-500">
                                    Show
                                    <select
                                        value={values.per_page}
                                        onChange={(e) =>
                                            router.get(
                                                path('/shop'),
                                                {
                                                    ...values,
                                                    per_page: e.target.value,
                                                },
                                                {
                                                    preserveScroll: true,
                                                    replace: true,
                                                },
                                            )
                                        }
                                        className="border border-[#ddd] bg-white px-2 py-2 text-xs text-[#333]">
                                        <option value="12">12</option>
                                        <option value="24">24</option>
                                        <option value="48">48</option>
                                    </select>
                                </label>
                            </div>
                            {products.data.length ? (
                                <div className={viewMode === 'grid' ? 'grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4' : 'flex flex-col gap-3'}>
                                    {products.data.map((product) => (
                                        <article
                                            key={product.id}
                                            className={
                                                viewMode === 'grid'
                                                    ? 'group border border-[#e8e8e8] bg-white p-2 transition hover:shadow-md'
                                                    : 'group flex gap-3 border border-[#e8e8e8] bg-white p-3 transition hover:shadow-md sm:gap-5'
                                            }>
                                            <Link href={path('/products/' + product.slug)} className={viewMode === 'grid' ? 'block' : 'flex min-w-0 flex-1 gap-3 sm:gap-5'}>
                                                <div className={viewMode === 'grid' ? 'relative aspect-[4/5] overflow-hidden bg-[#f3f3f3]' : 'relative aspect-square w-28 shrink-0 overflow-hidden bg-[#f3f3f3] sm:w-40'}>
                                                    {product.image_url ? (
                                                        <img src={product.image_url} alt={product.name} loading="lazy" className="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" />
                                                    ) : (
                                                        <div className="flex h-full items-center justify-center text-slate-400">
                                                            <Package className="h-9 w-9" />
                                                        </div>
                                                    )}
                                                    {!product.in_stock ? <span className="absolute left-2 top-2 bg-white/95 px-2 py-1 text-[9px] font-bold uppercase text-slate-600">Sold out</span> : null}
                                                </div>
                                                <div className={viewMode === 'grid' ? 'px-1 pb-2 pt-3' : 'flex min-w-0 flex-1 flex-col justify-center py-1'}>
                                                    <p className="min-h-4 text-[10px] uppercase tracking-wide text-slate-400">{product.category || 'General'}</p>
                                                    <h3 className="mt-1 line-clamp-2 text-xs font-semibold leading-5 text-[#444] sm:text-sm">{product.name}</h3>
                                                    {viewMode === 'list' && product.description ? <p className="mt-2 hidden line-clamp-2 text-sm text-slate-500 sm:block">{product.description}</p> : null}
                                                    <div className="mt-2 flex flex-wrap items-baseline gap-2">
                                                        <span
                                                            className="text-sm font-bold"
                                                            style={{
                                                                color: store.accent_color,
                                                            }}>
                                                            {money(product.price)}
                                                        </span>
                                                        {product.compare_at_price && Number(product.compare_at_price) > Number(product.price) ? (
                                                            <span className="text-[10px] text-slate-400 line-through">{money(product.compare_at_price)}</span>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            </Link>
                                            <div className="mt-2 flex items-center justify-between gap-2">
                                                <span className="text-[10px] text-amber-600">
                                                    ★ {product.rating.toFixed(1)} ({product.reviews_count})
                                                </span>
                                                <div className="flex gap-1">
                                                    <button
                                                        type="button"
                                                        disabled={isPathDemo}
                                                        title={isPathDemo ? 'Demo katalog' : product.is_wishlisted ? 'Remove from wishlist' : 'Add to wishlist'}
                                                        aria-label={product.is_wishlisted ? 'Remove from wishlist' : 'Add to wishlist'}
                                                        aria-pressed={product.is_wishlisted}
                                                        onClick={() =>
                                                            auth?.user
                                                                ? product.is_wishlisted
                                                                    ? router.delete('/account/wishlist/' + product.id, {
                                                                          preserveScroll: true,
                                                                      })
                                                                    : router.post(
                                                                          '/account/wishlist/' + product.slug,
                                                                          {},
                                                                          {
                                                                              preserveScroll: true,
                                                                          },
                                                                      )
                                                                : router.visit('/account/login')
                                                        }
                                                        className={'rounded border p-1.5 transition ' + (product.is_wishlisted ? 'border-rose-200 text-rose-600' : 'text-slate-600 hover:text-rose-600')}>
                                                        <Heart className={'h-3.5 w-3.5 ' + (product.is_wishlisted ? 'fill-rose-500' : '')} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={isPathDemo}
                                                        title={isPathDemo ? 'Demo katalog' : 'Compare product'}
                                                        onClick={() =>
                                                            router.post(
                                                                '/compare/' + product.slug,
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        className="rounded border p-1.5 text-slate-600 hover:text-slate-900">
                                                        <GitCompare className="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            ) : (
                                <div className="border border-dashed border-[#ddd] bg-white px-6 py-20 text-center">
                                    <Package className="mx-auto mb-3 h-9 w-9 text-slate-400" />
                                    <h2 className="font-semibold text-[#333]">No products found</h2>
                                    <p className="mt-1 text-sm text-slate-500">Try adjusting your filters or search terms.</p>
                                    <button type="button" onClick={clear} className="mt-4 text-sm font-semibold underline">
                                        Clear filters
                                    </button>
                                </div>
                            )}
                            {products.last_page > 1 ? (
                                <nav aria-label="Product pagination" className="mt-7 flex flex-wrap items-center justify-center gap-1.5">
                                    {products.links.map((link, index) => {
                                        const label = link.label
                                            .replace(/<[^>]*>/g, '')
                                            .replace(/&laquo;/g, '«')
                                            .replace(/&raquo;/g, '»')
                                            .replace(/&amp;/g, '&')
                                            .trim();
                                        const isPrevious = label.toLowerCase().includes('previous') || label === '«';
                                        const isNext = label.toLowerCase().includes('next') || label === '»';
                                        const displayLabel = isPrevious ? 'Previous' : isNext ? 'Next' : label;
                                        const className =
                                            'inline-flex min-h-10 min-w-10 items-center justify-center border px-3 text-sm font-medium transition ' +
                                            (link.active ? 'border-[#222] bg-[#222] text-white' : 'border-[#ddd] bg-white text-[#444] hover:border-[#222] hover:bg-[#f7f7f7]') +
                                            (!link.url ? ' cursor-not-allowed opacity-40' : '');
                                        return link.url ? (
                                            <Link key={index} href={link.url} preserveScroll preserveState aria-label={displayLabel} aria-current={link.active ? 'page' : undefined} className={className}>
                                                {displayLabel}
                                            </Link>
                                        ) : (
                                            <span key={index} aria-disabled="true" className={className}>
                                                {displayLabel}
                                            </span>
                                        );
                                    })}
                                </nav>
                            ) : null}
                        </section>
                    </div>
                </main>
            </StorefrontShell>
        </>
    );
}
