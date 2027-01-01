import { router, usePage, Link } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { useStorefrontPath } from '@/lib/storefront-path';
import { useEffect, useState } from 'react';
import { ArrowLeft, Check, Minus, Plus, ShoppingBag, LoaderCircle, Heart, GitCompare, Star, Share2 } from 'lucide-react';

type Variant = {
    id: number;
    name: string;
    sku: string;
    options: Record<string, string>;
    price: string;
    stock: number | null;
};
type Product = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    category: string | null;
    price: string;
    compare_at_price: string | null;
    weight_grams: number;
    images: { url: string; alt_text: string; is_primary: boolean }[];
    variants: Variant[];
    rating: number;
    reviews_count: number;
    is_wishlisted: boolean;
    reviews: {
        id: number;
        customer_name: string;
        rating: number;
        title: string | null;
        body: string;
        created_at: string;
    }[];
};
type RelatedProduct = {
    id: number;
    name: string;
    slug: string;
    price: string;
    image_url: string | null;
    in_stock: boolean;
};
type Props = {
    store: {
        name: string;
        currency: string;
        primary_color: string;
        accent_color: string;
    };
    product: Product;
    related_products: RelatedProduct[];
    cart_count: number;
};

export default function StorefrontProduct({ store, product, related_products, cart_count }: Props) {
    const { path, isPathDemo } = useStorefrontPath();
    const { auth, errors } = usePage<{
        auth?: { user?: { id: number } | null };
        errors?: Record<string, string>;
    }>().props;
    const [activeInfoTab, setActiveInfoTab] = useState<'description' | 'specifications' | 'reviews'>('description');
    const [rating, setRating] = useState(5);
    const [reviewTitle, setReviewTitle] = useState('');
    const [reviewBody, setReviewBody] = useState('');
    const availableVariant = product.variants.find((variant) => variant.stock === null || variant.stock > 0);
    const [variantId, setVariantId] = useState<number | null>(availableVariant?.id ?? product.variants[0]?.id ?? null);
    const [quantity, setQuantity] = useState(1);
    const [imageIndex, setImageIndex] = useState(
        Math.max(
            0,
            product.images.findIndex((image) => image.is_primary),
        ),
    );
    const [adding, setAdding] = useState(false);
    const [cartCount, setCartCount] = useState(cart_count);
    const [shareMessage, setShareMessage] = useState('');
    useEffect(() => setCartCount(cart_count), [cart_count]);
    const selected = product.variants.find((variant) => variant.id === variantId);
    const money = (amount: string | number) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: store.currency,
            maximumFractionDigits: 0,
        }).format(Number(amount));
    const availableStock = selected?.stock ?? null;
    const canAdd = Boolean(selected && (availableStock === null || availableStock > 0) && quantity <= (availableStock ?? 99));

    const shareProduct = async () => {
        const shareUrl = window.location.href;
        const shareData = { title: product.name, text: 'Check out ' + product.name, url: shareUrl };

        try {
            if (navigator.share) {
                await navigator.share(shareData);
                setShareMessage('Product shared successfully.');
                return;
            }

            await navigator.clipboard.writeText(shareUrl);
            setShareMessage('Product link copied to clipboard.');
        } catch (error) {
            if (error instanceof Error && error.name === 'AbortError') return;

            try {
                await navigator.clipboard.writeText(shareUrl);
                setShareMessage('Product link copied to clipboard.');
            } catch {
                setShareMessage('Unable to share this product. Please copy the page URL from your browser.');
            }
        }
    };

    const addToCart = () => {
        if (!selected || !canAdd) return;
        setAdding(true);
        router.post(
            '/cart/items',
            { product_variant_id: selected.id, quantity },
            {
                preserveScroll: true,
                onFinish: () => setAdding(false),
            },
        );
    };

    return (
        <StorefrontShell storeName={store.name} currency={store.currency} cartCount={cart_count} title={product.name}>
            <div className="min-h-screen bg-[#f3f4f5] text-slate-900">
                <main className="mx-auto max-w-7xl px-4 py-8 sm:px-8 sm:py-12">
                    <a href={path('/')} className="border bg-white p-3 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-slate-900">
                        <ArrowLeft className="h-4 w-4" /> Back to collection
                    </a>

                    <div className="mt-7 grid gap-8 lg:grid-cols-2 lg:gap-14">
                        <section className={'grid grid-cols-1 gap-3 ' + (product.images.length > 1 ? 'sm:grid-cols-[76px_minmax(0,1fr)]' : 'sm:grid-cols-1')}>
                            {product.images.length > 1 ? (
                                <div className="order-2 flex gap-2 overflow-x-auto sm:order-1 sm:flex-col">
                                    {product.images.map((image, index) => (
                                        <button
                                            key={image.url}
                                            type="button"
                                            onClick={() => setImageIndex(index)}
                                            aria-label={'View product image ' + (index + 1)}
                                            className={'h-16 w-16 shrink-0 overflow-hidden rounded-md border ' + (imageIndex === index ? 'border-slate-900' : 'border-black/10')}>
                                            <img src={image.url} alt="" className="h-full w-full object-cover" />
                                        </button>
                                    ))}
                                </div>
                            ) : null}
                            <div className="order-1 aspect-[4/5] overflow-hidden rounded-sm bg-white sm:order-2">
                                {product.images[imageIndex] ? (
                                    <img src={product.images[imageIndex].url} alt={product.images[imageIndex].alt_text} className="h-full w-full object-cover" />
                                ) : (
                                    <div className="flex h-full items-center justify-center text-slate-400">
                                        <ShoppingBag className="h-12 w-12" />
                                    </div>
                                )}
                            </div>
                        </section>

                        <section className="lg:py-6 p-4 border bg-white">
                            {product.category ? <p className="text-xs font-semibold uppercase tracking-[0.2em] text-[#fcb800]">{product.category}</p> : null}
                            <h1 className="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{product.name}</h1>
                            <div className="mt-3 flex items-center gap-2 text-sm text-amber-500">
                                <span className="inline-flex items-center gap-0.5" aria-label={product.rating + ' out of 5 stars'}>
                                    {Array.from({ length: 5 }, (_, index) => (
                                        <Star key={index} className={'h-4 w-4 ' + (index < Math.round(product.rating) ? 'fill-current' : '')} />
                                    ))}
                                </span>
                                <span className="text-xs text-slate-500">
                                    {product.rating.toFixed(1)} ({product.reviews_count} reviews)
                                </span>
                            </div>
                            <div className="mt-5 flex flex-wrap items-baseline gap-3">
                                <p className="text-xl font-semibold" style={{ color: store.accent_color }}>
                                    {money(selected?.price ?? product.price)}
                                </p>
                                {product.compare_at_price && Number(product.compare_at_price) > Number(selected?.price ?? product.price) ? (
                                    <p className="text-sm text-slate-400 line-through">{money(product.compare_at_price)}</p>
                                ) : null}
                            </div>

                            <div className="my-7 border-t border-black/10" />
                            {product.variants.length ? (
                                <div className="mt-8">
                                    <div className="mb-3 flex items-center justify-between">
                                        <h2 className="text-sm font-semibold">Choose your option</h2>
                                        {selected ? <span className="text-xs text-slate-500">{selected.name}</span> : null}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {product.variants.map((variant) => (
                                            <button
                                                key={variant.id}
                                                type="button"
                                                disabled={variant.stock !== null && variant.stock < 1}
                                                onClick={() => {
                                                    setVariantId(variant.id);
                                                    setQuantity(1);
                                                }}
                                                className={
                                                    'rounded-md border px-4 py-2.5 text-sm transition disabled:cursor-not-allowed disabled:opacity-35 ' +
                                                    (variantId === variant.id ? 'border-slate-900 bg-slate-900 text-white' : 'border-black/15 bg-white text-slate-700 hover:border-black/40')
                                                }>
                                                {variant.name || Object.values(variant.options).join(' / ')}
                                                {variantId === variant.id ? <Check className="ml-2 inline h-3.5 w-3.5" /> : null}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <p className="mt-7 text-sm text-rose-600">This product is not available for purchase yet.</p>
                            )}

                            {selected ? (
                                <div className="mt-5 flex items-center justify-between text-xs text-slate-500">
                                    <span>{selected.stock === null ? 'Available' : selected.stock > 0 ? selected.stock + ' in stock' : 'Out of stock'}</span>
                                    {Object.keys(selected.options).length ? (
                                        <span>
                                            {Object.entries(selected.options)
                                                .map(([key, value]) => key + ': ' + value)
                                                .join(' · ')}
                                        </span>
                                    ) : null}
                                </div>
                            ) : null}

                            <div className="mt-8 flex gap-3">
                                <div className="flex h-12 shrink-0 items-center rounded-sm border border-black/10 bg-white">
                                    <button
                                        type="button"
                                        aria-label="Decrease quantity"
                                        disabled={quantity <= 1}
                                        onClick={() => setQuantity((value) => Math.max(1, value - 1))}
                                        className="flex h-12 w-10 items-center justify-center disabled:opacity-30">
                                        <Minus className="h-4 w-4" />
                                    </button>
                                    <span className="w-8 text-center text-sm tabular-nums">{quantity}</span>
                                    <button
                                        type="button"
                                        aria-label="Increase quantity"
                                        disabled={quantity >= Math.min(99, availableStock ?? 99)}
                                        onClick={() => setQuantity((value) => Math.min(99, availableStock ?? 99, value + 1))}
                                        className="flex h-12 w-10 items-center justify-center disabled:opacity-30">
                                        <Plus className="h-4 w-4" />
                                    </button>
                                </div>
                                <button
                                    type="button"
                                    disabled={isPathDemo || !canAdd || adding}
                                    onClick={addToCart}
                                    className="flex min-w-0 flex-1 items-center justify-center gap-2 rounded-sm px-5 py-3 text-sm font-bold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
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
                            </div>

                            <div className="mt-4 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    disabled={isPathDemo}
                                    onClick={() =>
                                        auth?.user
                                            ? product.is_wishlisted
                                                ? router.delete('/account/wishlist/' + product.id, {
                                                      preserveScroll: true,
                                                  })
                                                : router.post('/account/wishlist/' + product.slug, {}, { preserveScroll: true })
                                            : router.visit('/account/login')
                                    }
                                    className="inline-flex items-center gap-2 border border-black/15 bg-white px-4 py-2.5 text-xs font-semibold">
                                    <Heart className={'h-4 w-4 ' + (product.is_wishlisted ? 'fill-rose-500 text-rose-500' : '')} />
                                    {product.is_wishlisted ? 'Saved to wishlist' : 'Add to wishlist'}
                                </button>
                                <button
                                    type="button"
                                    disabled={isPathDemo}
                                    onClick={() => router.post('/compare/' + product.slug, {}, { preserveScroll: true })}
                                    className="inline-flex items-center gap-2 border border-black/15 bg-white px-4 py-2.5 text-xs font-semibold">
                                    <GitCompare className="h-4 w-4" />
                                    Compare
                                </button>
                                {!isPathDemo && <Link href="/compare" className="self-center text-xs underline">
                                    View comparison
                                </Link>}
                                <button type="button" onClick={shareProduct} className="inline-flex items-center gap-2 border border-black/15 bg-white px-4 py-2.5 text-xs font-semibold">
                                    <Share2 className="h-4 w-4" />
                                    Share
                                </button>
                            </div>
                            {shareMessage ? <p role="status" aria-live="polite" className="mt-2 text-xs text-slate-500">{shareMessage}</p> : null}
                            <p className="mt-4 text-xs leading-5 text-slate-500">Secure checkout and delivery options are available at checkout.</p>
                        </section>
                    </div>

                    <section className="mt-16 overflow-hidden rounded-md border border-black/10 bg-white shadow-sm">
                        <div role="tablist" aria-label="Product information" className="flex flex-wrap gap-8 border-b border-black/10 bg-white px-6 pt-5 sm:px-8">
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeInfoTab === 'description'}
                                onClick={() => setActiveInfoTab('description')}
                                className={
                                    'border-b-2 px-1 pb-4 text-sm font-semibold transition ' +
                                    (activeInfoTab === 'description' ? 'border-[#fcb800] text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-900')
                                }>
                                Description
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeInfoTab === 'specifications'}
                                onClick={() => setActiveInfoTab('specifications')}
                                className={
                                    'border-b-2 px-1 pb-4 text-sm font-semibold transition ' +
                                    (activeInfoTab === 'specifications' ? 'border-[#fcb800] text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-900')
                                }>
                                Specifications
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeInfoTab === 'reviews'}
                                onClick={() => setActiveInfoTab('reviews')}
                                className={
                                    'border-b-2 px-1 pb-4 text-sm font-semibold transition ' + (activeInfoTab === 'reviews' ? 'border-[#fcb800] text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-900')
                                }>
                                Reviews ({product.reviews_count})
                            </button>
                        </div>
                        <div role="tabpanel" className="min-h-48 bg-white px-6 py-7 sm:px-8">
                            {activeInfoTab === 'description' ? (
                                <div className="max-w-4xl overflow-x-auto">
                                    <table className="w-full border-collapse text-left text-sm">
                                        <tbody>
                                            <tr className="border-y border-black/10">
                                                <th scope="row" className="w-40 bg-slate-50 px-4 py-4 font-semibold text-slate-700">
                                                    Description
                                                </th>
                                                <td className="whitespace-pre-line px-4 py-4 leading-7 text-slate-600">{product.description || 'A considered piece, selected for your everyday collection.'}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            ) : null}
                            {activeInfoTab === 'specifications' ? (
                                <div className="max-w-3xl">
                                    <h2 className="text-lg font-semibold">Product specifications</h2>
                                    <div className="mt-4 overflow-x-auto">
                                        <table className="w-full border-collapse text-left text-sm">
                                            <tbody>
                                                {product.category ? (
                                                    <tr className="border-y border-black/10">
                                                        <th scope="row" className="w-2/5 bg-slate-50 px-4 py-3 font-medium text-slate-600">
                                                            Category
                                                        </th>
                                                        <td className="px-4 py-3 font-medium text-slate-800">{product.category}</td>
                                                    </tr>
                                                ) : null}
                                                <tr className="border-y border-black/10">
                                                    <th scope="row" className="w-2/5 bg-slate-50 px-4 py-3 font-medium text-slate-600">
                                                        Product weight
                                                    </th>
                                                    <td className="px-4 py-3 font-medium text-slate-800">
                                                        {product.weight_grams >= 1000
                                                            ? (product.weight_grams / 1000).toLocaleString('id-ID', {
                                                                  maximumFractionDigits: 2,
                                                              }) + ' kg'
                                                            : product.weight_grams + ' g'}
                                                    </td>
                                                </tr>
                                                {selected?.sku ? (
                                                    <tr className="border-y border-black/10">
                                                        <th scope="row" className="w-2/5 bg-slate-50 px-4 py-3 font-medium text-slate-600">
                                                            SKU
                                                        </th>
                                                        <td className="px-4 py-3 font-medium text-slate-800">{selected.sku}</td>
                                                    </tr>
                                                ) : null}
                                                {selected?.name ? (
                                                    <tr className="border-y border-black/10">
                                                        <th scope="row" className="w-2/5 bg-slate-50 px-4 py-3 font-medium text-slate-600">
                                                            Selected variant
                                                        </th>
                                                        <td className="px-4 py-3 font-medium text-slate-800">{selected.name}</td>
                                                    </tr>
                                                ) : null}
                                                {selected &&
                                                    Object.entries(selected.options).map(([key, value]) => (
                                                        <tr key={key} className="border-y border-black/10">
                                                            <th scope="row" className="w-2/5 bg-slate-50 px-4 py-3 font-medium capitalize text-slate-600">
                                                                {key.replace(/[_-]/g, ' ')}
                                                            </th>
                                                            <td className="px-4 py-3 font-medium text-slate-800">{value}</td>
                                                        </tr>
                                                    ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            ) : null}
                            {activeInfoTab === 'reviews' ? (
                                <>
                                    <h2 className="text-2xl font-semibold">Customer reviews</h2>
                                    <p className="mt-1 text-sm text-slate-500">
                                        Average rating: {product.rating.toFixed(1)} out of 5 · {product.reviews_count} reviews
                                    </p>
                                    {auth?.user ? (
                                        <form
                                            onSubmit={(event) => {
                                                event.preventDefault();
                                                router.post(
                                                    '/products/' + product.slug + '/reviews',
                                                    {
                                                        rating,
                                                        title: reviewTitle,
                                                        body: reviewBody,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () => {
                                                            setReviewTitle('');
                                                            setReviewBody('');
                                                        },
                                                    },
                                                );
                                            }}
                                            className="mt-6 grid max-w-2xl gap-3 border bg-white p-5">
                                            <h3 className="font-semibold">Write a review</h3>
                                            <p className="text-xs text-slate-500">Reviews are available to customers with a successfully paid order containing this product.</p>
                                            {errors?.review ? (
                                                <div role="alert" aria-live="polite" className="border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                                                    {errors.review}
                                                </div>
                                            ) : null}
                                            <label className="text-sm">
                                                Your rating
                                                <select value={rating} onChange={(e) => setRating(Number(e.target.value))} className="mt-1 block w-full border p-2">
                                                    <option value={5}>5 - Excellent</option>
                                                    <option value={4}>4 - Very good</option>
                                                    <option value={3}>3 - Good</option>
                                                    <option value={2}>2 - Fair</option>
                                                    <option value={1}>1 - Poor</option>
                                                </select>
                                            </label>
                                            <input value={reviewTitle} onChange={(e) => setReviewTitle(e.target.value)} placeholder="Review title (optional)" className="border p-2 text-sm" />
                                            <textarea
                                                required
                                                minLength={10}
                                                maxLength={3000}
                                                value={reviewBody}
                                                onChange={(e) => setReviewBody(e.target.value)}
                                                placeholder="Share your experience..."
                                                className="min-h-28 border p-2 text-sm"
                                            />
                                            <button className="w-fit bg-[#222] px-5 py-3 text-sm font-semibold text-white">Submit review</button>
                                        </form>
                                    ) : (
                                        <p className="mt-5 text-sm text-slate-600">
                                            <Link href="/account/login" className="font-semibold underline">
                                                Sign in
                                            </Link>{' '}
                                            to write a review after purchasing this product.
                                        </p>
                                    )}

                                    {product.reviews.length ? (
                                        <div className="mt-7 grid max-w-3xl gap-4">
                                            {product.reviews.map((review) => (
                                                <article key={review.id} className="border-b border-black/10 pb-4">
                                                    <div className="flex items-center justify-between">
                                                        <strong className="text-sm">{review.customer_name}</strong>
                                                        <span className="inline-flex items-center gap-0.5 text-amber-500" aria-label={review.rating + ' out of 5 stars'}>
                                                            {Array.from({ length: 5 }, (_, index) => (
                                                                <Star key={index} className={'h-3.5 w-3.5 ' + (index < review.rating ? 'fill-current' : '')} />
                                                            ))}
                                                        </span>
                                                    </div>
                                                    {review.title ? <h3 className="mt-2 text-sm font-semibold">{review.title}</h3> : null}
                                                    <p className="mt-1 whitespace-pre-line text-sm leading-6 text-slate-600">{review.body}</p>
                                                    <time className="mt-2 block text-xs text-slate-400">{review.created_at}</time>
                                                </article>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="mt-5 text-sm text-slate-500">No reviews yet.</p>
                                    )}
                                </>
                            ) : null}
                        </div>
                    </section>

                    {related_products.length ? (
                        <section className="mt-20 border-t border-black/10 pt-10">
                            <h2 className="text-2xl font-semibold tracking-tight">You may also like</h2>
                            <div className="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-6">
                                {related_products.map((item) => (
                                    <div className="bg-white p-4 m-2">
                                        <a key={item.id} href={path('/products/' + item.slug)} className="group min-w-0">
                                            <div className="aspect-[4/5] overflow-hidden rounded-md bg-[#eeece7]">
                                                {item.image_url ? <img src={item.image_url} alt={item.name} loading="lazy" className="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" /> : null}
                                            </div>
                                            <h3 className="mt-3 text-sm font-medium">{item.name}</h3>
                                            <p className="mt-1 text-sm font-semibold">{money(item.price)}</p>
                                        </a>
                                    </div>
                                ))}
                            </div>
                        </section>
                    ) : null}
                </main>
            </div>
        </StorefrontShell>
    );
}
