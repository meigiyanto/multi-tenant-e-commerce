import { Form, Link } from '@inertiajs/react';
import { ClipboardList, Package } from 'lucide-react';
import CustomerAccountLayout from '@/layouts/storefront/customer-account-layout';
import OrderNumberCopy from '@/components/order-number-copy';

type RefundRequest = {
    status: string;
    reason: string;
    refund_reference: string | null;
    result_notes: string | null;
    created_at: string | null;
} | null;
type Order = {
    order_number: string;
    store_name: string;
    status: string;
    payment_status: string;
    items_count: number;
    total: string;
    currency: string;
    placed_at: string | null;
    tracking_url: string;
    can_confirm_receipt: boolean;
    customer_confirmed_at: string | null;
    complaint_until: string | null;
    can_request_refund: boolean;
    refund_request: RefundRequest;
    items: OrderItem[];
};
type OrderItem = {
    product_id: number | null;
    name: string;
    image_url: string | null;
    product_url: string | null;
    variant_name: string | null;
    sku: string | null;
    options: Record<string, string> | null;
    quantity: number;
    unit_price: string;
    line_total: string;
};
type Props = { store: { name: string; currency: string }; orders: Order[] };

export default function CustomerOrders({ store, orders }: Props) {
    const money = (amount: string, currency: string) =>
        new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(Number(amount));
    return (
        <CustomerAccountLayout title="My orders" storeName={store.name}>
            {orders.length ? (
                <div className="space-y-4">
                    {orders.map((order) => (
                        <article key={order.order_number} className="rounded-lg border border-black/10 bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="text-xs text-slate-500">Order number</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                        <p className="font-semibold">{order.order_number}</p>
                                        <OrderNumberCopy value={order.order_number} />
                                    </div>
                                    <p className="mt-1 text-xs text-slate-500">
                                        Purchased from <strong>{order.store_name}</strong>
                                    </p>
                                    <p className="mt-1 text-xs text-slate-500">{order.placed_at ? new Date(order.placed_at).toLocaleString('en-US') : 'Date unavailable'}</p>
                                </div>
                                <div className="text-right">
                                    <p className="font-semibold">{money(order.total, order.currency)}</p>
                                    <p className="mt-1 text-xs capitalize text-slate-500">{order.payment_status.replaceAll('_', ' ')}</p>
                                </div>
                            </div>
                            {order.items.length ? (
                                <div className="mt-4 border-t border-black/5 pt-4">
                                    <h3 className="mb-3 text-sm font-semibold">Order items</h3>
                                    <div className="space-y-3">
                                        {order.items.map((item, index) => (
                                            <div key={`${item.product_id ?? 'item'}-${index}`} className="flex flex-col gap-3 rounded-md border border-black/10 p-3 sm:flex-row sm:items-center">
                                                <div className="h-20 w-20 shrink-0 overflow-hidden rounded-md bg-slate-100">
                                                    {item.image_url ? (
                                                        <img src={item.image_url} alt={item.name} loading="lazy" className="h-full w-full object-cover" />
                                                    ) : (
                                                        <div className="flex h-full items-center justify-center text-slate-400">
                                                            <Package className="h-7 w-7" />
                                                        </div>
                                                    )}
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    {item.product_url ? (
                                                        <Link href={item.product_url} className="text-sm font-semibold hover:underline">{item.name}</Link>
                                                    ) : (
                                                        <p className="text-sm font-semibold">{item.name}</p>
                                                    )}
                                                    {item.variant_name ? <p className="mt-1 text-xs text-slate-500">Variant: {item.variant_name}</p> : null}
                                                    {item.sku ? <p className="mt-1 text-xs text-slate-500">SKU: {item.sku}</p> : null}
                                                    {item.options && Object.keys(item.options).length ? (
                                                        <p className="mt-1 text-xs text-slate-500">{Object.entries(item.options).map(([key, value]) => `${key}: ${value}`).join(' · ')}</p>
                                                    ) : null}
                                                    <p className="mt-1 text-xs text-slate-500">Qty: {item.quantity} × {money(item.unit_price, order.currency)}</p>
                                                </div>
                                                <p className="shrink-0 text-sm font-semibold sm:text-right">{money(item.line_total, order.currency)}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : null}
                            <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-black/5 pt-4">
                                <div className="flex items-center gap-2 text-sm text-slate-600">
                                    <Package className="h-4 w-4" />
                                    {order.items_count} {order.items_count === 1 ? 'item' : 'items'} · <span className="capitalize">{order.status.replaceAll('_', ' ')}</span>
                                </div>
                                <a href={order.tracking_url} className="text-sm font-semibold underline underline-offset-4">
                                    Track order
                                </a>
                            </div>
                            {order.can_confirm_receipt ? (
                                <div className="mt-4 rounded-md bg-emerald-50 p-3 text-sm">
                                    <p className="font-semibold">Paket sudah diterima kurir (POD tercatat).</p>
                                    {order.complaint_until ? (
                                        <p className="mt-1 text-slate-600">Masa komplain sampai {new Date(order.complaint_until).toLocaleString('id-ID')}.</p>
                                    ) : null}
                                    <Form action={`/account/orders/${order.order_number}/confirm-receipt`} method="post" className="mt-3">
                                        <button type="submit" className="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">
                                            Pesanan diterima
                                        </button>
                                    </Form>
                                </div>
                            ) : null}
                            {order.customer_confirmed_at ? (
                                <p className="mt-4 text-sm text-emerald-700">Penerimaan terkonfirmasi pada {new Date(order.customer_confirmed_at).toLocaleString('id-ID')}.</p>
                            ) : null}
                            {order.refund_request ? (
                                <div className="mt-4 rounded-md bg-slate-50 p-3 text-sm">
                                    <p className="font-semibold">
                                        Refund request: <span className="capitalize">{order.refund_request.status.replaceAll('_', ' ')}</span>
                                    </p>
                                    <p className="mt-1 text-slate-600">{order.refund_request.result_notes ?? 'Your request is being reviewed. We will update you when there is a result.'}</p>
                                    {order.refund_request.refund_reference ? <p className="mt-1 text-xs text-slate-500">Refund reference: {order.refund_request.refund_reference}</p> : null}
                                </div>
                            ) : null}
                            {order.can_request_refund ? (
                                <Form action={`/account/orders/${order.order_number}/refund-requests`} method="post" className="mt-4 space-y-2 border-t border-black/5 pt-4">
                                    <label className="block text-sm font-medium">
                                        Request a refund
                                        <textarea
                                            name="reason"
                                            required
                                            minLength={5}
                                            maxLength={3000}
                                            rows={2}
                                            placeholder="Tell us why you are requesting a refund."
                                            className="mt-1 w-full rounded-md border border-black/15 p-3 text-sm"
                                        />
                                    </label>
                                    <button type="submit" className="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white">
                                        Submit refund request
                                    </button>
                                    <p className="text-xs text-slate-500">Refund requests are reviewed by the platform team. Submission does not guarantee approval.</p>
                                </Form>
                            ) : null}
                        </article>
                    ))}
                </div>
            ) : (
                <div className="rounded-lg border border-dashed border-black/15 bg-white px-6 py-16 text-center">
                    <ClipboardList className="mx-auto h-9 w-9 text-slate-400" />
                    <h2 className="mt-3 font-semibold">No orders yet</h2>
                    <p className="mt-1 text-sm text-slate-500">Your purchases from all stores will appear here.</p>
                    <Link href="/" className="mt-5 inline-flex rounded-md bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white">
                        Start shopping
                    </Link>
                </div>
            )}
        </CustomerAccountLayout>
    );
}
