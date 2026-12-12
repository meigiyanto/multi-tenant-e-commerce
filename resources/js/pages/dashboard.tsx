import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import Heading from '@/components/heading';
import OrderNumberCopy from '@/components/order-number-copy';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import type { DashboardInvitation } from '@/types';
import { ArrowUpRight, Bell, Package, Plus, ShoppingBag, Store as StoreIcon } from 'lucide-react';

type StoreSummary = {
    id: number; name: string; slug: string; status: string; currency: string;
    total_orders: number; pending_orders: number; paid_orders: number; active_products: number; can_manage: boolean;
};
type RecentOrder = {
    id: number; order_number: string; customer_name: string; status: string; payment_status: string;
    total: string; currency: string; store_id: number; store_name: string | null; placed_at: string | null;
};
type Props = {
    pendingInvitations?: DashboardInvitation[];
    team: { id: number; name: string; slug: string };
    storesUrl: string;
    stats: { total_stores: number; active_stores: number; total_orders: number; pending_orders: number; paid_orders: number; paid_revenue_by_currency: { currency: string; amount: string }[] };
    stores: StoreSummary[];
    recentOrders: RecentOrder[];
};

function money(amount: string, currency: string): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency }).format(Number(amount));
}
function variant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'paid' || status === 'processing' || status === 'active') return 'default';
    if (status === 'failed' || status === 'cancelled' || status === 'expired') return 'destructive';
    if (status === 'pending') return 'secondary';
    return 'outline';
}

export default function Dashboard({ pendingInvitations = [], team, storesUrl, stats, stores, recentOrders }: Props) {
    const [showInvitations, setShowInvitations] = useState(pendingInvitations.length > 0);
    const cards = [
        { label: 'Toko aktif', value: stats.active_stores, icon: StoreIcon },
        { label: 'Total pesanan', value: stats.total_orders, icon: ShoppingBag },
        { label: 'Menunggu pembayaran', value: stats.pending_orders, icon: Bell },
        { label: 'Pesanan dibayar', value: stats.paid_orders, icon: Package },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <PendingInvitationsModal invitations={pendingInvitations} open={pendingInvitations.length > 0 && showInvitations} onOpenChange={setShowInvitations} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <Heading title="Dashboard" description={'Ringkasan aktivitas bisnis ' + team.name + '.'} />
                    <Button asChild><Link href={storesUrl}><StoreIcon /> Kelola toko</Link></Button>
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => {
                        const Icon = card.icon;
                        return <article key={card.label} className="rounded-xl border p-4">
                            <div className="flex items-center justify-between text-sm text-muted-foreground"><span>{card.label}</span><Icon className="h-4 w-4" /></div>
                            <p className="mt-3 text-2xl font-semibold tabular-nums">{card.value.toLocaleString('id-ID')}</p>
                        </article>;
                    })}
                </section>

                <section className="rounded-xl border p-4">
                    <p className="text-sm text-muted-foreground">Omzet dari pesanan yang sudah dibayar</p>
                    {stats.paid_revenue_by_currency.length ? <div className="mt-2 flex flex-wrap gap-6">{stats.paid_revenue_by_currency.map((item) => <div key={item.currency}><p className="text-2xl font-semibold tabular-nums">{money(item.amount, item.currency)}</p><p className="text-xs text-muted-foreground">{item.currency}</p></div>)}</div> : <p className="mt-2 text-sm text-muted-foreground">Belum ada pembayaran diterima.</p>}
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <div><h2 className="font-semibold">Toko</h2><p className="text-sm text-muted-foreground">Pilih toko untuk membuka ruang operasionalnya.</p></div>
                        <Button variant="outline" size="sm" asChild><Link href={storesUrl}>Semua toko <ArrowUpRight /></Link></Button>
                    </div>
                    {stores.length ? <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {stores.map((store) => <article key={store.id} className="rounded-xl border p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex items-center gap-2"><StoreIcon className="h-5 w-5 text-muted-foreground" /><h3 className="font-semibold">{store.name}</h3></div>
                                <Badge variant={variant(store.status)}>{store.status}</Badge>
                            </div>
                            <div className="mt-4 grid grid-cols-2 gap-3 text-sm">
                                <div><p className="text-muted-foreground">Pesanan</p><p className="font-semibold">{store.total_orders.toLocaleString('id-ID')}</p></div>
                                <div><p className="text-muted-foreground">Menunggu bayar</p><p className="font-semibold">{store.pending_orders.toLocaleString('id-ID')}</p></div>
                                <div><p className="text-muted-foreground">Sudah dibayar</p><p className="font-semibold">{store.paid_orders.toLocaleString('id-ID')}</p></div>
                                <div><p className="text-muted-foreground">Produk aktif</p><p className="font-semibold">{store.active_products.toLocaleString('id-ID')}</p></div>
                            </div>
                            {store.can_manage ? <Button asChild className="mt-4 w-full" variant="outline"><Link href={storesUrl + '/' + store.id + '/dashboard'}>Buka dashboard toko <ArrowUpRight /></Link></Button> : <p className="mt-4 text-xs text-muted-foreground">Akses operasional toko dibatasi oleh peran tim.</p>}
                        </article>)}
                    </div> : <div className="rounded-xl border border-dashed p-8 text-center">
                        <StoreIcon className="mx-auto mb-3 h-8 w-8 text-muted-foreground" />
                        <p className="font-medium">Belum ada toko</p>
                        <p className="mt-1 text-sm text-muted-foreground">Buat toko untuk mulai mengelola katalog, pesanan, dan pengiriman.</p>
                        <Button asChild className="mt-4"><Link href={storesUrl}><Plus /> Buat toko</Link></Button>
                    </div>}
                </section>

                <section className="space-y-3">
                    <div><h2 className="font-semibold">Pesanan terbaru</h2><p className="text-sm text-muted-foreground">Aktivitas pesanan dari seluruh toko dalam tim ini.</p></div>
                    {recentOrders.length ? <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full min-w-[760px] text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground"><tr><th className="px-4 py-3">Pesanan</th><th className="px-4 py-3">Toko</th><th className="px-4 py-3">Pelanggan</th><th className="px-4 py-3">Total</th><th className="px-4 py-3">Status</th><th className="px-4 py-3">Pembayaran</th></tr></thead>
                            <tbody className="divide-y">{recentOrders.map((order) => <tr key={order.id}>
                                <td className="px-4 py-3"><div className="flex items-center gap-2"><span className="font-medium">{order.order_number}</span><OrderNumberCopy value={order.order_number} /></div><p className="text-xs text-muted-foreground">{order.placed_at ? new Date(order.placed_at).toLocaleString('id-ID') : '—'}</p></td>
                                <td className="px-4 py-3">{order.store_name ?? '—'}</td><td className="px-4 py-3">{order.customer_name}</td>
                                <td className="px-4 py-3 font-medium">{money(order.total, order.currency)}</td><td className="px-4 py-3"><Badge variant={variant(order.status)}>{order.status}</Badge></td><td className="px-4 py-3"><Badge variant={variant(order.payment_status)}>{order.payment_status}</Badge></td>
                            </tr>)}</tbody>
                        </table>
                    </div> : <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">Belum ada pesanan dari toko di tim ini.</div>}
                </section>
            </div>
        </>
    );
}

Dashboard.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [{ title: 'Dashboard', href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/' }],
});
