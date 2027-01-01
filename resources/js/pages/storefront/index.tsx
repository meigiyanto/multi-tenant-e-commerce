import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import StorefrontHeader from '@/components/storefront/storefront-header';
import StorefrontFooter from '@/components/storefront/storefront-footer';
import { useStorefrontPath } from '@/lib/storefront-path';
import { CreditCard, Headset, Heart, Package, Undo2, Search, Truck, X, LoaderCircle, LogOut, Menu, Grid2X2 } from 'lucide-react';

type Variant = {
    id: number;
    name: string;
    options: Record<string, string>;
    price: string;
    stock: number | null;
};
type StoreCategory = { id: number; name: string; slug: string };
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
    variants: Variant[];
};
type Props = {
    auth: {
        user: { id: number; name: string; email: string } | null;
        isPlatformAdmin: boolean;
    };
    store: {
        name: string;
        slug: string;
        currency: string;
        description: string;
        logo_url: string | null;
        banner_url: string | null;
        primary_color: string;
        accent_color: string;
        navigation: { label: string; url: string }[];
        contact: { email: string; phone: string; address: string };
    };
    products: Product[];
    categories: StoreCategory[];
    domain: string | null;
    cart_count: number;
};

export default function StorefrontIndex({ store, products, categories: storeCategories, domain, cart_count }: Props) {
    const { path, isPathDemo } = useStorefrontPath();
    const { auth } = usePage<Props>().props;
    const [active, setActive] = useState<Product | null>(null);
    const [variantId, setVariantId] = useState<number | null>(null);
    const [cartCount, setCartCount] = useState(cart_count);
    const [adding, setAdding] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [mobileSearchOpen, setMobileSearchOpen] = useState(false);
    const [accountMenuOpen, setAccountMenuOpen] = useState(false);
    const [departmentMenuOpen, setDepartmentMenuOpen] = useState(false);
    useEffect(() => setCartCount(cart_count), [cart_count]);
    const categoryGroups = useMemo(
        () =>
            Object.entries(
                products.reduce<Record<string, Product[]>>((groups, product) => {
                    if (product.category) (groups[product.category] ??= []).push(product);
                    return groups;
                }, {}),
            ).sort((a, b) => b[1].length - a[1].length || a[0].localeCompare(b[0])),
        [products],
    );
    const directoryCategories = categoryGroups.slice(0, 10);
    const categories = categoryGroups.slice(0, 6);
    const money = (price: string | number) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: store.currency,
            maximumFractionDigits: 0,
        }).format(Number(price));
    const openProduct = (product: Product) => {
        setActive(product);
        setVariantId(product.variants.find((v) => v.stock === null || v.stock > 0)?.id ?? product.variants[0]?.id ?? null);
    };
    const selected = active?.variants.find((v) => v.id === variantId);

    return (
        <>
            <Head title={store.name} />
            <div className="min-h-screen bg-[#f3f4f5] text-[#222]">
                <StorefrontHeader storeName={store.name} currency={store.currency} logoUrl={store.logo_url} cartCount={cartCount} categories={storeCategories} navigation={store.navigation} />

                <main className="pb-20 md:pb-0">
                    <section className="mx-auto max-w-[1320px] px-4 pt-6 sm:px-6">
                        <div className="relative isolate min-h-[310px] overflow-hidden bg-[#d8d8d8] sm:min-h-[390px]">
                            {store.banner_url ? (
                                <img src={store.banner_url} alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" />
                            ) : (
                                <div className="absolute inset-0 -z-20 bg-gradient-to-br from-[#3c4547] via-[#697477] to-[#c1b7a3]" />
                            )}
                            <div className="absolute inset-0 -z-10 bg-gradient-to-r from-black/65 via-black/30 to-transparent" />
                            <div className="flex min-h-[310px] items-center px-7 py-10 sm:min-h-[390px] sm:px-12">
                                <div className="max-w-xl text-white">
                                    <p className="inline-flex bg-[#fcb800] px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#222]">Welcome to {store.name}</p>
                                    <h1 className="mt-5 text-3xl font-extrabold leading-[1.08] tracking-tight sm:text-5xl">{store.name}</h1>
                                    <p className="mt-4 max-w-lg text-sm leading-6 text-white/90">{store.description || 'Discover products selected for your everyday needs.'}</p>
                                    <a href={path('/shop')} className="mt-7 inline-flex items-center bg-[#fcb800] px-6 py-3.5 text-xs font-extrabold uppercase tracking-wide text-[#222] transition hover:bg-[#edaa00]">
                                        Shop now <span className="ml-4 text-base">›</span>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div className="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-2">
                            <a href="#collection" className="relative flex min-h-[145px] items-end overflow-hidden bg-[#e9e5df] p-5 sm:min-h-[185px]">
                                <div className="absolute inset-0 bg-gradient-to-br from-[#d9d1c5] to-[#f3f0ea]" />
                                <div className="relative">
                                    <p className="text-[10px] font-bold uppercase tracking-[0.16em] text-[#777]">Explore more</p>
                                    <h2 className="mt-2 text-lg font-extrabold leading-tight text-[#292929] sm:text-xl">
                                        Find your
                                        <br />
                                        next favorite
                                    </h2>
                                    <span className="mt-3 inline-block border-b border-[#333] pb-1 text-[10px] font-bold uppercase tracking-wide">Shop collection</span>
                                </div>
                            </a>
                            <a href="#collection" className="relative flex min-h-[145px] items-end overflow-hidden bg-[#e5e8e9] p-5 sm:min-h-[185px]">
                                <div className="absolute inset-0 bg-gradient-to-br from-[#d6dfe0] to-[#f1f3f2]" />
                                <div className="relative">
                                    <p className="text-[10px] font-bold uppercase tracking-[0.16em] text-[#777]">Store selection</p>
                                    <h2 className="mt-2 text-lg font-extrabold leading-tight text-[#292929] sm:text-xl">
                                        Quality for
                                        <br />
                                        every day
                                    </h2>
                                    <span className="mt-3 inline-block border-b border-[#333] pb-1 text-[10px] font-bold uppercase tracking-wide">Discover now</span>
                                </div>
                            </a>
                        </div>

                        <div className="mt-6 grid grid-cols-2 border border-[#e8e8e8] bg-white sm:grid-cols-4">
                            {[
                                {
                                    icon: Truck,
                                    title: 'Free Delivery',
                                    description: 'On eligible orders',
                                },
                                {
                                    icon: Undo2,
                                    title: 'Easy Return',
                                    description: 'Simple return process',
                                },
                                {
                                    icon: Headset,
                                    title: '24/7 Customer Support',
                                    description: 'Here when you need us',
                                },
                                {
                                    icon: CreditCard,
                                    title: 'Secure Payment',
                                    description: 'Protected checkout',
                                },
                            ].map(({ icon: Icon, title, description }) => (
                                <div key={title} className="flex items-center gap-3 border-b border-r border-[#f0f0f0] p-6 last:border-r-0 sm:border-b-0">
                                    <Icon aria-hidden="true" className="h-6 w-6 shrink-0 text-[#d9a000]" />
                                    <div>
                                        <p className="text-xs font-bold text-[#333]">{title}</p>
                                        <p className="mt-1 text-[10px] text-[#888]">{description}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                    <section aria-labelledby="category-directory-title" className="mx-auto max-w-[1320px] px-4 pt-10 sm:px-6">
                        <div className="mb-4 flex items-end justify-between border-b border-[#e5e5e5] pb-3">
                            <div>
                                <p className="text-[11px] font-bold uppercase tracking-[0.18em]" style={{ color: store.primary_color }}>
                                    Explore the store
                                </p>
                                <h2 id="category-directory-title" className="mt-1 text-lg font-extrabold uppercase tracking-tight text-[#333]">
                                    Categories
                                </h2>
                            </div>
                            <span className="text-xs text-[#888]">{directoryCategories.length} categories</span>
                        </div>
                        {directoryCategories.length ? (
                            <div className="grid grid-cols-5 gap-2">
                                {directoryCategories.map(([categoryName], index) => (
                                    <a
                                        key={categoryName}
                                        href={`#category-${categories.findIndex(([name]) => name === categoryName)}`}
                                        onClick={(event) => {
                                            if (categories.findIndex(([name]) => name === categoryName) < 0) {
                                                event.preventDefault();
                                                router.get(path('/shop'), {
                                                    category: categoryName,
                                                });
                                            }
                                        }}
                                        className="flex min-h-16 min-w-0 items-center justify-center border border-[#e8e8e8] bg-white px-1.5 py-3 text-center text-[10px] font-semibold leading-tight text-[#444] transition hover:border-[#fcb800] hover:bg-[#fffaf0] sm:px-2 sm:text-xs">
                                        {categoryName}
                                    </a>
                                ))}
                            </div>
                        ) : (
                            <p className="border border-dashed border-[#ddd] bg-white px-4 py-6 text-center text-sm text-slate-500">No categories available.</p>
                        )}
                    </section>
                    <section id="collection" className="mx-auto max-w-[1320px] scroll-mt-24 px-4 pb-16 pt-8 sm:px-6">
                        <div className="mb-7 flex items-end justify-between border-b border-[#e5e5e5] pb-4">
                            <div>
                                <p className="text-[11px] font-bold uppercase tracking-[0.18em]" style={{ color: store.primary_color }}>
                                    Browse by department
                                </p>
                                <h2 className="mt-1 text-xl font-extrabold uppercase tracking-tight text-[#333] sm:text-2xl">Top categories</h2>
                            </div>
                            <span className="text-xs text-[#888]">Showing {categories.length} categories</span>
                        </div>
                        {categories.length ? (
                            categories.map(([categoryName, categoryProducts], index) => (
                                <section key={categoryName} id={`category-${index}`} className="mb-10 scroll-mt-28 border border-[#e8e8e8] bg-white">
                                    <div className="flex items-center justify-between border-b border-[#ededed] px-4 py-4 sm:px-5">
                                        <div>
                                            <h2 className="text-base font-extrabold uppercase tracking-wide text-[#333] sm:text-lg">{categoryName}</h2>
                                            <p className="mt-1 text-[11px] text-[#888]">{categoryProducts.length} products</p>
                                        </div>
                                        <a href={path(`/shop?category=${encodeURIComponent(categoryName)}`)} className="text-[11px] font-bold uppercase tracking-wide text-[#777] transition hover:text-[#222]">
                                            View category <span aria-hidden="true">›</span>
                                        </a>
                                    </div>
                                    <div className="flex gap-3 overflow-x-auto p-3 sm:gap-4 sm:p-4">
                                        {categoryProducts.slice(0, 6).map((product) => (
                                            <article key={product.id} className="group w-[155px] shrink-0 border border-[#ededed] bg-white p-2 transition hover:shadow-md sm:w-[190px]">
                                                <button type="button" onClick={() => openProduct(product)} className="block w-full text-left">
                                                    <div className="relative aspect-[4/5] overflow-hidden bg-[#f3f3f3]">
                                                        {product.image_url ? (
                                                            <img src={product.image_url} alt={product.name} loading="lazy" className="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" />
                                                        ) : (
                                                            <div className="flex h-full items-center justify-center text-slate-400">
                                                                <Package className="h-9 w-9" />
                                                            </div>
                                                        )}
                                                        {!product.in_stock ? (
                                                            <span className="absolute left-2 top-2 bg-white/95 px-2 py-1 text-[9px] font-semibold uppercase tracking-wide text-slate-600">Sold out</span>
                                                        ) : null}
                                                    </div>
                                                    <div className="pt-3">
                                                        <h3 className="line-clamp-2 min-h-10 text-xs font-medium leading-5 text-[#444] sm:text-sm">{product.name}</h3>
                                                        <div className="mt-2 flex flex-wrap items-baseline gap-1.5">
                                                            <span
                                                                className="text-xs font-bold sm:text-sm"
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
                                                </button>
                                            </article>
                                        ))}
                                    </div>
                                </section>
                            ))
                        ) : (
                            <div className="border border-dashed border-[#ddd] bg-white px-6 py-16 text-center">
                                <Package className="mx-auto mb-3 h-8 w-8 text-slate-400" />
                                <h3 className="font-semibold text-[#333]">No products available yet</h3>
                                <p className="mt-1 text-sm text-slate-500">Products will appear here when they are added to your store.</p>
                            </div>
                        )}
                    </section>
                </main>

                <StorefrontFooter storeName={store.name} />
            </div>

            <div className="fixed inset-x-0 bottom-0 z-40 border-t border-[#e5e5e5] bg-white shadow-[0_-3px_12px_rgba(0,0,0,0.08)] md:hidden">
                {mobileMenuOpen ? (
                    <div className="absolute bottom-full left-0 right-0 max-h-[60vh] overflow-y-auto border-t border-[#e5e5e5] bg-white p-3 shadow-lg">
                        <div className="grid gap-1">
                            <a href={path('/')} onClick={() => setMobileMenuOpen(false)} className="px-3 py-3 text-sm font-semibold text-[#333] hover:bg-[#f7f7f7]">
                                Home
                            </a>
                            <a href="#collection" onClick={() => setMobileMenuOpen(false)} className="px-3 py-3 text-sm font-semibold text-[#333] hover:bg-[#f7f7f7]">
                                Shop
                            </a>
                            {store.navigation.map((item, i) => (
                                <a key={i} href={item.url} onClick={() => setMobileMenuOpen(false)} className="px-3 py-3 text-sm font-semibold text-[#333] hover:bg-[#f7f7f7]">
                                    {item.label}
                                </a>
                            ))}
                            <Link href="/account/orders" onClick={() => setMobileMenuOpen(false)} className="px-3 py-3 text-sm font-semibold text-[#333] hover:bg-[#f7f7f7]">
                                Track your order
                            </Link>
                        </div>
                    </div>
                ) : null}
                {mobileSearchOpen ? (
                    <form action="/shop" method="get" className="absolute bottom-full left-0 right-0 flex gap-2 border-t border-[#e5e5e5] bg-white p-3 shadow-lg">
                        <input name="q" placeholder="I'm shopping for..." autoFocus className="min-w-0 flex-1 border border-[#ddd] px-3 py-2.5 text-sm outline-none focus:border-[#fcb800]" />
                        <button type="submit" aria-label="Search" className="flex items-center justify-center bg-[#fcb800] px-4 text-[#222]">
                            <Search className="h-5 w-5" />
                        </button>
                    </form>
                ) : null}
                <div className={'grid ' + (auth.user ? 'grid-cols-5' : 'grid-cols-4')}>
                    <button
                        type="button"
                        onClick={() => {
                            setMobileMenuOpen((open) => !open);
                            setMobileSearchOpen(false);
                        }}
                        aria-expanded={mobileMenuOpen}
                        className={'flex flex-col items-center gap-1 py-2.5 text-[10px] font-semibold ' + (mobileMenuOpen ? 'text-[#b88600]' : 'text-[#555]')}>
                        <Menu className="h-5 w-5" />
                        Menu
                    </button>
                    <a
                        href="#category-directory-title"
                        onClick={() => {
                            setMobileMenuOpen(false);
                            setMobileSearchOpen(false);
                        }}
                        className="flex flex-col items-center gap-1 py-2.5 text-[10px] font-semibold text-[#555]">
                        <Grid2X2 className="h-5 w-5" />
                        Categories
                    </a>
                    <button
                        type="button"
                        onClick={() => {
                            setMobileSearchOpen((open) => !open);
                            setMobileMenuOpen(false);
                        }}
                        aria-expanded={mobileSearchOpen}
                        className={'flex flex-col items-center gap-1 py-2.5 text-[10px] font-semibold ' + (mobileSearchOpen ? 'text-[#b88600]' : 'text-[#555]')}>
                        <Search className="h-5 w-5" />
                        Search
                    </button>
                    <Link
                        href="/account/orders"
                        onClick={() => {
                            setMobileMenuOpen(false);
                            setMobileSearchOpen(false);
                        }}
                        className="flex flex-col items-center gap-1 py-2.5 text-[10px] font-semibold text-[#555]">
                        <Heart className="h-5 w-5" />
                        Wishlist
                    </Link>
                    {auth.user ? (
                        <button type="button" onClick={() => router.post('/account/logout')} className="flex flex-col items-center gap-1 py-2.5 text-[10px] font-semibold text-rose-700">
                            <LogOut className="h-5 w-5" />
                            Log out
                        </button>
                    ) : null}
                </div>
            </div>
            {active ? (
                <div role="presentation" onClick={() => setActive(null)} className="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-6">
                    <section
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="product-dialog-title"
                        onClick={(e) => e.stopPropagation()}
                        className="relative max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-t-md bg-white sm:rounded-md">
                        <button
                            type="button"
                            onClick={() => setActive(null)}
                            aria-label="Close product details"
                            className="absolute right-3 top-3 z-10 flex h-10 w-10 items-center justify-center rounded-md bg-white/95 shadow-sm">
                            <X className="h-5 w-5" />
                        </button>
                        <div className="grid sm:grid-cols-2">
                            <div className="aspect-[4/5] bg-[#eeece7] sm:aspect-auto sm:min-h-[500px]">
                                {active.image_url ? (
                                    <img src={active.image_url} alt={active.name} className="h-full w-full object-cover" />
                                ) : (
                                    <div className="flex h-full min-h-64 items-center justify-center text-slate-400">
                                        <Package className="h-12 w-12" />
                                    </div>
                                )}
                            </div>
                            <div className="p-6 sm:p-10">
                                {active.category ? <p className="text-xs font-medium uppercase tracking-[0.18em] text-slate-500">{active.category}</p> : null}
                                <h2 id="product-dialog-title" className="mt-2 pr-8 text-2xl font-semibold tracking-tight sm:text-3xl">
                                    {active.name}
                                </h2>
                                <p className="mt-4 text-lg font-semibold" style={{ color: store.accent_color }}>
                                    {money(selected?.price ?? active.price)}
                                </p>
                                <p className="mt-5 whitespace-pre-line text-sm leading-6 text-slate-600">{active.description || 'A considered piece for your everyday wardrobe.'}</p>
                                <a href={path('/products/' + active.slug)} className="mt-3 inline-flex text-sm font-semibold underline underline-offset-4">
                                    View full product details
                                </a>
                                {active.variants.length ? (
                                    <div className="mt-6">
                                        <p className="mb-2 text-sm font-medium">Choose option</p>
                                        <div className="flex flex-wrap gap-2">
                                            {active.variants.map((v) => (
                                                <button
                                                    key={v.id}
                                                    type="button"
                                                    disabled={v.stock !== null && v.stock < 1}
                                                    onClick={() => setVariantId(v.id)}
                                                    className={
                                                        'rounded-md border px-3 py-2 text-sm transition disabled:cursor-not-allowed disabled:opacity-40 ' +
                                                        (variantId === v.id ? 'border-slate-900 bg-slate-900 text-white' : 'border-black/15 bg-white text-slate-700')
                                                    }>
                                                    {v.name || Object.values(v.options).join(' / ')}
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                ) : null}
                                {selected ? (
                                    <p className="mt-4 text-xs text-slate-500">
                                        {selected.stock === null ? 'Available' : selected.stock > 0 ? selected.stock + ' in stock' : 'Out of stock'}
                                        {Object.keys(selected.options).length
                                            ? ' · ' +
                                              Object.entries(selected.options)
                                                  .map(([k, v]) => k + ': ' + v)
                                                  .join(' · ')
                                            : ''}
                                    </p>
                                ) : null}
                                <div className="mt-8 border-t border-black/10 pt-5">
                                    <button
                                        type="button"
                                        disabled={isPathDemo || !selected || adding || (selected.stock !== null && selected.stock < 1)}
                                        onClick={() => {
                                            if (!selected || adding) return;
                                            setAdding(true);
                                            router.post(
                                                '/cart/items',
                                                {
                                                    product_variant_id: selected.id,
                                                    quantity: 1,
                                                },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () => setActive(null),
                                                    onFinish: () => setAdding(false),
                                                },
                                            );
                                        }}
                                        className="flex w-full items-center justify-center gap-2 rounded-md px-5 py-3 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
                                        style={{
                                            backgroundColor: store.primary_color,
                                        }}>
                                        {adding ? (
                                            <>
                                                <LoaderCircle className="h-4 w-4 animate-spin" /> Processing...
                                            </>
                                        ) : (
                                            isPathDemo ? 'Demo katalog — belanja di subdomain toko' : 'Add to cart'
                                        )}
                                    </button>
                                    {!active.variants.length ? <p className="mt-3 text-xs text-rose-600">This product has no active purchase variant yet.</p> : null}
                                    <button type="button" onClick={() => setActive(null)} className="mt-3 w-full rounded-md border border-black/10 px-5 py-3 text-sm font-semibold text-slate-700">
                                        Continue browsing
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            ) : null}
        </>
    );
}
