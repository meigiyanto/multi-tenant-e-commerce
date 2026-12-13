import { Form, router } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { useEffect } from 'react';
import { Package } from 'lucide-react';
import OrderNumberCopy from '@/components/order-number-copy';
import OrderLifecycleTimeline from '@/components/order-lifecycle-timeline';

type Props = {
    store: { name: string; currency: string };
    order: {
        order_number: string;
        status: string;
        payment_status: string;
        placed_at: string | null;
        shipped_at: string | null;
        delivered_at: string | null;
        estimated_delivery_start_at: string | null;
        estimated_delivery_end_at: string | null;
        shipping_courier: string | null;
        shipping_service: string | null;
        tracking_number: string | null;
        shipping_mode: string | null;
        is_simulated_shipment: boolean;
        tracking_url: string | null;
        tracking_status: string | null;
        courier_delivered_at: string | null;
        courier_received_by: string | null;
        tracking_events: { description: string; city: string; occurred_at: string }[];
        destination: string | null;
        tracking_token: string;
        customer_can_confirm_delivery: boolean;
        timeline: {
            milestones: { key: string; title: string; description: string; state: 'complete' | 'current' | 'upcoming' | 'cancelled'; at: string | null }[];
            courier_events: { description: string; city?: string; occurred_at: string }[];
            refund: { status: string; reason: string; created_at: string | null; reviewed_at: string | null; return_status: string | null; return_received_at: string | null; return_inspected_at: string | null; return_notes: string | null; resolved_at: string | null; refund_reference: string | null; result_notes: string | null } | null;
        };
    };
};



export default function OrderTracking({ store, order }: Props) {
    useEffect(() => {
        const interval = window.setInterval(() => router.reload({ only: ['order'] }), 30000);
        return () => window.clearInterval(interval);
    }, []);

    const date = (value: string | null) =>
        value
            ? new Date(value).toLocaleString('en-US', {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                  timeZone: 'Asia/Jakarta',
              })
            : 'Pending';
    const etaDate = (value: string) =>
        new Date(value).toLocaleDateString('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' });
    return (
        <StorefrontShell storeName={store.name} title="Track your order">
            <main className="min-h-screen bg-[#faf9f6] px-4 py-10 text-slate-900 sm:py-16">
                <div className="mx-auto max-w-2xl">
                    <a href="/" className="text-lg font-semibold">
                        {store.name}
                    </a>
                    <section className="mt-8 rounded-xl border border-black/10 bg-white p-6 sm:p-8">
                        <div className="flex items-center gap-3">
                            <Package className="h-7 w-7" />
                            <div>
                                <p className="text-xs uppercase tracking-widest text-slate-500">Order tracking</p>
                                <h1 className="text-2xl font-semibold">Track your order</h1>
                            </div>
                        </div>
                        {order.is_simulated_shipment ? (
                            <div className="mt-5 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="rounded-full bg-amber-200 px-2 py-1 text-xs font-bold tracking-wide">SIMULASI</span>
                                    <p className="font-semibold">Pesanan dummy — tidak ada pengiriman fisik</p>
                                </div>
                                <p className="mt-2 text-sm">Seluruh status ekspedisi, perjalanan kurir, dan konfirmasi penerimaan di halaman ini hanya untuk menguji alur Nuvora. Tidak ada paket yang diserahkan kepada ekspedisi atau dikirim ke alamat customer.</p>
                            </div>
                        ) : null}
                        <div className="mt-6 flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 p-4">
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-slate-500">Order number</p>
                                <p className="break-all font-semibold">{order.order_number}</p>
                            </div>
                            <OrderNumberCopy value={order.order_number} />
                        </div>
                        <div className="mt-5 grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <p className="text-slate-500">Order status</p>
                                <p className="mt-1 font-semibold capitalize">{order.status}</p>
                            </div>
                            <div>
                                <p className="text-slate-500">Payment status</p>
                                <p className="mt-1 font-semibold capitalize">{order.payment_status}</p>
                            </div>
                        </div>
                        <div className="mt-8">
                            <h2 className="font-semibold">Delivery details</h2>
                            <div className="mt-3 space-y-2 rounded-lg border p-4 text-sm">
                                <p>{order.is_simulated_shipment ? 'Ekspedisi simulasi · ' + (order.shipping_service ?? 'Layanan dummy') : [order.shipping_courier, order.shipping_service].filter(Boolean).join(' · ') || 'Courier not assigned yet'}</p>
                                <div className="rounded-md bg-blue-50 p-3">
                                    <p className="text-xs text-slate-600">{order.is_simulated_shipment ? 'Estimasi simulasi (bukan jadwal pengiriman nyata)' : 'Estimated delivery'}</p>
                                    <p className="mt-1 font-semibold">
                                        {order.estimated_delivery_start_at && order.estimated_delivery_end_at
                                            ? order.estimated_delivery_start_at === order.estimated_delivery_end_at
                                                ? etaDate(order.estimated_delivery_start_at)
                                                : etaDate(order.estimated_delivery_start_at) + ' – ' + etaDate(order.estimated_delivery_end_at)
                                            : order.status === 'shipped' ? 'The courier did not provide an estimated delivery range for this service' : 'Estimated arrival will be shown after the order is handed to the courier'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-slate-500">{order.is_simulated_shipment ? 'Referensi simulasi (bukan nomor resi)' : 'Tracking number'}</p>
                                    <p className="font-semibold">{order.tracking_number ?? 'Not available yet'}</p>
                                </div>
                                {order.tracking_url ? (
                                    <a href={order.tracking_url} target="_blank" rel="noreferrer" className="inline-flex font-medium text-blue-700 underline">
                                        Open courier tracking
                                    </a>
                                ) : null}
                                {order.destination ? <p className="border-t pt-2 text-slate-500">Destination: {order.destination}</p> : null}
                            </div>
                        </div>
                        {order.tracking_number ? (
                            <div className="mt-8">
                                <h2 className="font-semibold">Courier tracking</h2>
                                {order.tracking_status ? <p className="mt-2 text-sm font-medium">Latest status: {order.tracking_status}</p> : null}
                                {order.courier_delivered_at ? (
                                    <div className="mt-3 rounded-md bg-emerald-50 p-3 text-sm">
                                        <p className="font-semibold">Delivered by courier</p>
                                        <p className="mt-1">{order.courier_delivered_at}</p>
                                        {order.courier_received_by ? <p className="mt-1">Received by: {order.courier_received_by}</p> : null}
                                    </div>
                                ) : null}

                            </div>
                        ) : null}
                        <div className="mt-8"><OrderLifecycleTimeline {...order.timeline} /></div>
                        {order.customer_can_confirm_delivery ? (
                            <div className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                                <h2 className="font-semibold text-emerald-900">Paket sudah diterima?</h2>
                                <p className="mt-1 text-sm text-emerald-800">Ini pesanan dummy. Tombol ini hanya menguji perubahan status menjadi selesai di Nuvora; tidak menyatakan bahwa barang fisik telah diterima.</p>
                                <Form action={'/track/' + order.order_number + '/confirm-delivery'} method="post" className="mt-3">
                                    <input type="hidden" name="token" value={order.tracking_token} />
                                    <button type="submit" className="w-full rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white">Konfirmasi Penerimaan (Simulasi)</button>
                                </Form>
                            </div>
                        ) : null}
                        <p className="mt-6 text-xs leading-5 text-slate-500">{order.is_simulated_shipment ? 'Seluruh data perjalanan pada pesanan ini merupakan data simulasi dan bukan bukti pengiriman.' : 'Delivery estimates are based on the selected courier service. Manifest updates are shown only when the courier provider makes them available.'}</p>
                        <a href="/track" className="mt-4 inline-flex text-sm font-medium text-blue-700 underline">Lacak pesanan lain</a>
                    </section>
                </div>
            </main>
        </StorefrontShell>
    );
}
