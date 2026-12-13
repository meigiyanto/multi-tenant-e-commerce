import { CheckCircle2, Circle, Clock3, RotateCcw, Truck } from 'lucide-react';

type Milestone = {
    key: string;
    title: string;
    description: string;
    state: 'complete' | 'current' | 'upcoming' | 'cancelled';
    at: string | null;
};
type CourierEvent = { description: string; city?: string; occurred_at: string; source?: 'simulation' | 'provider'; status?: string };
type Refund = {
    status: string;
    reason: string;
    created_at: string | null;
    reviewed_at: string | null;
    return_status: string | null;
    return_received_at: string | null;
    return_inspected_at: string | null;
    return_notes: string | null;
    resolved_at: string | null;
    refund_reference: string | null;
    result_notes: string | null;
};
type Props = {
    milestones: Milestone[];
    courier_events: CourierEvent[];
    refund: Refund | null;
    locale?: string;
};

function date(value: string | null, locale: string): string {
    return value ? new Date(value).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }) : 'Belum tercatat';
}

function label(value: string): string {
    return value.replaceAll('_', ' ');
}

export default function OrderLifecycleTimeline({ milestones, courier_events, refund, locale = 'id-ID' }: Props) {
    return (
        <section className="rounded-xl border bg-white p-4 sm:p-5">
            <h2 className="font-semibold">Timeline perjalanan pesanan</h2>
            {courier_events.some((event) => event.source === 'simulation') ? (
                <div className="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
                    <p className="font-semibold">SIMULASI — bukan pengiriman nyata</p>
                    <p className="mt-1">Peristiwa ekspedisi di bawah dibuat oleh sistem untuk pengujian. Tidak ada paket fisik, petugas ekspedisi, atau kurir yang terlibat.</p>
                </div>
            ) : null}
            <ol className="mt-5 space-y-5">
                {milestones.map((item) => (
                    <li key={item.key} className="flex gap-3">
                        <span className={`mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${item.state === 'complete' ? 'bg-emerald-100 text-emerald-700' : item.state === 'current' ? 'bg-blue-100 text-blue-700' : item.state === 'cancelled' ? 'bg-slate-200 text-slate-500' : 'bg-slate-100 text-slate-400'}`}>
                            {item.state === 'complete' ? <CheckCircle2 className="h-4 w-4" /> : item.state === 'current' ? <Clock3 className="h-4 w-4" /> : <Circle className="h-4 w-4" />}
                        </span>
                        <div className="min-w-0 flex-1 border-b pb-4 last:border-0">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">{item.title}</p>
                                <span className="text-xs capitalize text-slate-500">{item.state === 'complete' ? 'Selesai' : item.state === 'current' ? 'Sedang berlangsung' : item.state === 'cancelled' ? 'Dibatalkan' : 'Menunggu'}</span>
                            </div>
                            <p className="mt-1 text-sm text-slate-600">{item.description}</p>
                            {item.at ? <p className="mt-1 text-xs text-slate-500">{date(item.at, locale)}</p> : null}
                        </div>
                    </li>
                ))}
            </ol>
            {courier_events.length ? (
                <div className="mt-3 border-t pt-4">
                    <div className="flex items-center gap-2 font-semibold"><Truck className="h-4 w-4" /> {courier_events.some((event) => event.source === 'simulation') ? 'Riwayat simulasi pengiriman' : 'Riwayat aktual dari ekspedisi'}</div>
                    <ol className="mt-4 space-y-4">
                        {courier_events.map((event, index) => (
                            <li key={index} className="border-l-2 border-slate-200 pl-4">
                                <p className="text-sm font-medium">{event.description || 'Pembaruan pengiriman'}</p>
                                {event.source === 'simulation' ? <span className="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[11px] text-amber-800">SIMULASI</span> : null}
                                {event.city ? <p className="mt-1 text-xs text-slate-500">{event.city}</p> : null}
                                <p className="mt-1 text-xs text-slate-500">{event.occurred_at || 'Waktu tidak tersedia'}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            ) : null}
            <div className="mt-4 border-t pt-4">
                <div className="flex items-center gap-2 font-semibold"><RotateCcw className="h-4 w-4" /> Retur dan refund</div>
                {refund ? (
                    <div className="mt-3 space-y-3 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-medium">Pengajuan: {label(refund.status)}</p>
                            <span className="rounded-full bg-slate-100 px-2 py-1 text-xs capitalize">{label(refund.return_status ?? 'not_started')}</span>
                        </div>
                        <p className="text-slate-600">{refund.reason}</p>
                        <ol className="space-y-3 border-l-2 border-slate-200 pl-4">
                            <li><p className="font-medium">Customer mengajukan retur/refund</p><p className="text-xs text-slate-500">{date(refund.created_at, locale)}</p></li>
                            {refund.reviewed_at ? <li><p className="font-medium">Pengajuan ditinjau</p><p className="text-xs text-slate-500">{date(refund.reviewed_at, locale)}</p></li> : null}
                            {refund.return_received_at ? <li><p className="font-medium">Barang retur diterima</p><p className="text-xs text-slate-500">{date(refund.return_received_at, locale)}</p></li> : null}
                            {refund.return_inspected_at ? <li><p className="font-medium">Pemeriksaan barang selesai</p><p className="text-xs text-slate-500">{date(refund.return_inspected_at, locale)}</p>{refund.return_notes ? <p className="mt-1 text-slate-600">{refund.return_notes}</p> : null}</li> : null}
                            {refund.return_inspected_at && refund.return_status === 'accepted' ? <li><p className="font-medium">Stok dipulihkan ke inventori toko</p><p className="text-xs text-slate-500">Barang lolos pemeriksaan dan dicatat kembali ke stok pada {date(refund.return_inspected_at, locale)}.</p></li> : null}
                            {refund.return_inspected_at && refund.return_status === 'rejected' ? <li><p className="font-medium">Barang tidak dikembalikan ke stok jual</p><p className="text-xs text-slate-500">Hasil pemeriksaan menyatakan barang tidak layak dimasukkan kembali ke inventori.</p></li> : null}
                            {refund.resolved_at ? <li><p className="font-medium">{refund.status === 'refunded' ? 'Refund diselesaikan' : refund.status === 'rejected' ? 'Pengajuan ditolak' : 'Pengajuan diselesaikan'}</p><p className="text-xs text-slate-500">{date(refund.resolved_at, locale)}</p></li> : null}
                        </ol>
                        {refund.result_notes ? <p className="rounded-md bg-slate-50 p-3 text-slate-600">{refund.result_notes}</p> : null}
                        {refund.refund_reference ? <p className="text-xs text-slate-500">Referensi refund: {refund.refund_reference}</p> : null}
                    </div>
                ) : (
                    <p className="mt-2 text-sm text-slate-500">Belum ada pengajuan retur atau refund untuk pesanan ini. Setelah pesanan diterima, customer dapat mengajukan melalui akun customer jika memenuhi ketentuan.</p>
                )}
            </div>
        </section>
    );
}
