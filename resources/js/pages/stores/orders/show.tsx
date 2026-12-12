import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Bell, RefreshCw, Truck } from 'lucide-react';
import OrderNumberCopy from '@/components/order-number-copy';
import OrderLifecycleTimeline from '@/components/order-lifecycle-timeline';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Props = {
    team: { name: string; slug: string };
    store: { id: number; name: string; currency: string };
    order: {
        id: number;
        order_number: string;
        status: string;
        payment_status: string;
        customer: { name: string; email: string; phone: string };
        shipping: {
            address: string;
            city: string;
            province: string;
            postal_code: string;
            destination_label: string | null;
            provider: string | null;
            courier: string | null;
            service: string | null;
            booking_status: string;
            mode: string | null;
            booking_reference: string | null;
            booked_at: string | null;
            handover_method: string | null;
            handover_recipient: string | null;
            handover_reference: string | null;
            handover_notes: string | null;
            handed_over_at: string | null;
            can_confirm_handover: boolean;
            can_simulate_handover: boolean;
            can_advance_simulation: boolean;
            simulation_next_step: { key: string; status: string; description: string } | null;
            simulation_events: { event_key: string; description: string; occurred_at: string | null }[];
            can_simulate_booking: boolean;
            etd: string | null;
            estimated_delivery_start_at: string | null;
            estimated_delivery_end_at: string | null;
            tracking_number: string | null;
            tracking_url: string | null;
            customer_tracking_url: string;
            shipped_at: string | null;
            delivered_at: string | null;
        };
        preparation: {
            status: 'not_started' | 'in_progress' | 'ready';
            checklist: Record<string, boolean>;
            package_weight_grams: number | null;
            package_length_cm: string | number | null;
            package_width_cm: string | number | null;
            package_height_cm: string | number | null;
            package_count: number;
            notes: string | null;
            started_at: string | null;
            ready_at: string | null;
            can_update: boolean;
        };
        customer_note: string | null;
        currency: string;
        subtotal: string;
        shipping_amount: string;
        discount_amount: string;
        total: string;
        placed_at: string | null;
        items: {
            id: number;
            product_name: string;
            variant_name: string;
            sku: string;
            quantity: number;
            unit_price: string;
            line_total: string;
        }[];
        notifications: {
            id: number;
            channel: string;
            recipient: string;
            status: string;
            provider: string | null;
            provider_message_id: string | null;
            last_error: string | null;
            retryable: boolean;
            queued_at: string | null;
            sent_at: string | null;
            delivered_at: string | null;
            read_at: string | null;
            failed_at: string | null;
        }[];
        payments: {
            id: number;
            gateway: string;
            status: string;
            amount: string;
            currency: string;
            created_at: string | null;
        }[];
        history: {
            id: number;
            from_status: string | null;
            to_status: string;
            note: string | null;
            actor: string | null;
            created_at: string | null;
        }[];
        timeline: {
            milestones: { key: string; title: string; description: string; state: 'complete' | 'current' | 'upcoming' | 'cancelled'; at: string | null }[];
            courier_events: { description: string; city?: string; occurred_at: string }[];
            refund: { status: string; reason: string; created_at: string | null; reviewed_at: string | null; return_status: string | null; return_received_at: string | null; return_inspected_at: string | null; return_notes: string | null; resolved_at: string | null; refund_reference: string | null; result_notes: string | null } | null;
        };
        next_status: string | null;
    };
};

function money(amount: string, currency: string): string {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency,
    }).format(Number(amount));
}

function title(value: string): string {
    return value.replaceAll('_', ' ');
}

function deliveryDate(value: string | null): string {
    return value ? new Date(value).toLocaleDateString('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' }) : '—';
}

export default function StoreOrderShow({ team, store, order }: Props) {
    const base = '/settings/teams/' + team.slug + '/stores/' + store.id;
    const address = [order.shipping.address, order.shipping.city, order.shipping.province, order.shipping.postal_code].filter(Boolean).join(', ');

    return (
        <>
            <Head title={order.order_number + ' — ' + store.name} />
            <div className="flex flex-col gap-6">
                <div className="m-2">
                    <Button asChild variant="outline" size="sm" className="mb-2">
                        <Link href={base + '/orders'}>
                            <ArrowLeft /> Go back
                        </Link>
                    </Button>
                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div>
                            <Heading variant="small" title={order.order_number} description={order.placed_at ? 'Placed ' + new Date(order.placed_at).toLocaleString('en-US') : 'Order details'} />
                            <OrderNumberCopy value={order.order_number} className="mt-2" />
                        </div>
                        <div className="flex gap-2">
                            <Badge>{title(order.status)}</Badge>
                            <Badge variant="secondary">Payment: {title(order.payment_status)}</Badge>
                        </div>
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(280px,1fr)]">
                    <div className="space-y-4">
                        <section className="rounded-xl border p-4">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Order preparation</h2>
                                <Badge variant={order.preparation.status === 'ready' ? 'default' : 'secondary'}>
                                    {title(order.preparation.status)}
                                </Badge>
                            </div>
                            <p className="mb-3 text-sm text-muted-foreground">
                                {order.preparation.status === 'ready'
                                    ? 'The package is marked ready for courier handover.'
                                    : order.preparation.status === 'in_progress'
                                      ? 'The store is preparing and packing this order.'
                                      : 'Start checking the products and preparing the package.'}
                            </p>
                            {order.preparation.started_at ? (
                                <p className="mb-1 text-xs text-muted-foreground">Started: {new Date(order.preparation.started_at).toLocaleString('id-ID')}</p>
                            ) : null}
                            {order.preparation.ready_at ? (
                                <p className="mb-3 text-xs text-muted-foreground">Ready: {new Date(order.preparation.ready_at).toLocaleString('id-ID')}</p>
                            ) : null}
                            {order.preparation.can_update ? (
                                <Form action={base + '/orders/' + order.id + '/preparation'} method="patch" className="space-y-4">
                                    <div className="space-y-2">
                                        <h3 className="text-sm font-medium">Preparation checklist</h3>
                                        {([
                                            ['items_verified', 'Check product names, variants, and quantities'],
                                            ['stock_verified', 'Verify stock availability'],
                                            ['items_picked', 'Pick products from inventory'],
                                            ['quality_checked', 'Inspect product condition and quality'],
                                            ['packed', 'Pack the order securely'],
                                            ['label_prepared', 'Prepare shipping label and documents'],
                                            ['handover_ready', 'Confirm the package is ready for courier handover'],
                                        ] as [string, string][]).map(([key, label]) => (
                                            <label key={key} className="flex items-start gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    name={'preparation_checklist[' + key + ']'}
                                                    value="1"
                                                    defaultChecked={Boolean(order.preparation.checklist[key])}
                                                    className="mt-0.5 h-4 w-4 rounded border-input"
                                                />
                                                <span>{label}</span>
                                            </label>
                                        ))}
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label className="mb-1 block text-sm font-medium" htmlFor="package-weight">Actual package weight (grams)</label>
                                            <input id="package-weight" name="package_weight_grams" type="number" min="1" max="1000000" defaultValue={order.preparation.package_weight_grams ?? ''} placeholder="e.g. 1250" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                        </div>
                                        <div>
                                            <label className="mb-1 block text-sm font-medium" htmlFor="package-count">Number of packages</label>
                                            <input id="package-count" name="package_count" type="number" min="1" max="100" required defaultValue={order.preparation.package_count} className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                        </div>
                                        {([
                                            ['package-length', 'package_length_cm', 'Length (cm)', order.preparation.package_length_cm],
                                            ['package-width', 'package_width_cm', 'Width (cm)', order.preparation.package_width_cm],
                                            ['package-height', 'package_height_cm', 'Height (cm)', order.preparation.package_height_cm],
                                        ] as [string, string, string, string | number | null][]).map(([id, name, label, value]) => (
                                            <div key={name}>
                                                <label className="mb-1 block text-sm font-medium" htmlFor={id}>{label}</label>
                                                <input id={id} name={name} type="number" min="0.01" max="10000" step="0.01" defaultValue={value ?? ''} placeholder="Optional" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                            </div>
                                        ))}
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-sm font-medium" htmlFor="preparation-notes">Preparation notes</label>
                                        <textarea id="preparation-notes" name="preparation_notes" rows={3} maxLength={2000} defaultValue={order.preparation.notes ?? ''} placeholder="Internal notes about packing or handling" className="w-full rounded-md border bg-background p-3 text-sm" />
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-sm font-medium" htmlFor="preparation-status">Preparation status</label>
                                        <select id="preparation-status" name="preparation_status" defaultValue={order.preparation.status === 'ready' ? 'ready' : 'in_progress'} className="h-10 w-full rounded-md border bg-background px-3 text-sm">
                                            <option value="in_progress">In progress</option>
                                            <option value="ready">Ready for courier handover</option>
                                        </select>
                                    </div>
                                    <p className="rounded-md bg-muted p-2 text-xs text-muted-foreground">
                                        Marking the order ready does not book a courier, create an AWB, or deduct inventory again. Complete every checklist item before selecting Ready.
                                    </p>
                                    <Button type="submit" className="w-full">Save preparation</Button>
                                </Form>
                            ) : (
                                <div className="space-y-2 text-sm">
                                    <p>Package count: {order.preparation.package_count}</p>
                                    {order.preparation.package_weight_grams ? <p>Actual weight: {order.preparation.package_weight_grams} g</p> : null}
                                    {order.preparation.package_length_cm && order.preparation.package_width_cm && order.preparation.package_height_cm ? (
                                        <p>Dimensions: {order.preparation.package_length_cm} × {order.preparation.package_width_cm} × {order.preparation.package_height_cm} cm</p>
                                    ) : null}
                                    {order.preparation.notes ? <p className="text-muted-foreground">{order.preparation.notes}</p> : null}
                                </div>
                            )}
                        </section>

                        <section className="rounded-xl border">
                            <div className="border-b p-4">
                                <h2 className="font-semibold">Items</h2>
                            </div>
                            <div className="divide-y">
                                {order.items.map((item) => (
                                    <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                                        <div>
                                            <p className="font-medium">{item.product_name}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {item.variant_name} · SKU {item.sku}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.quantity} × {money(item.unit_price, order.currency)}
                                            </p>
                                        </div>
                                        <p className="font-medium tabular-nums">{money(item.line_total, order.currency)}</p>
                                    </div>
                                ))}
                            </div>
                            <dl className="space-y-2 border-t p-4 text-sm">
                                <div className="flex justify-between gap-3">
                                    <dt className="text-muted-foreground">Subtotal</dt>
                                    <dd>{money(order.subtotal, order.currency)}</dd>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <dt className="text-muted-foreground">Shipping</dt>
                                    <dd>{money(order.shipping_amount, order.currency)}</dd>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <dt className="text-muted-foreground">Discount</dt>
                                    <dd>−{money(order.discount_amount, order.currency)}</dd>
                                </div>
                                <div className="flex justify-between gap-3 border-t pt-3 font-semibold">
                                    <dt>Total</dt>
                                    <dd>{money(order.total, order.currency)}</dd>
                                </div>
                            </dl>
                        </section>

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Order status history</h2>
                            {order.history.length ? (
                                <ol className="space-y-4">
                                    {order.history.map((entry) => (
                                        <li key={entry.id} className="border-l-2 pl-4">
                                            <p className="font-medium">
                                                {entry.from_status ? title(entry.from_status) + ' → ' : ''}
                                                {title(entry.to_status)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {entry.actor ?? 'System'} · {entry.created_at ? new Date(entry.created_at).toLocaleString('en-US') : '—'}
                                            </p>
                                            {entry.note ? <p className="mt-1 text-sm">{entry.note}</p> : null}
                                        </li>
                                    ))}
                                </ol>
                            ) : (
                                <p className="text-sm text-muted-foreground">No status history recorded.</p>
                            )}
                        </section>
                        <OrderLifecycleTimeline {...order.timeline} />
                    </div>

                    <aside className="space-y-4">
                        {order.next_status && order.next_status !== 'shipped' ? (
                            <section className="rounded-xl border p-4">
                                <div className="mb-3 flex items-center gap-2">
                                    <Truck className="h-4 w-4 text-muted-foreground" />
                                    <h2 className="font-semibold">Fulfillment</h2>
                                </div>
                                <p className="mb-3 text-sm text-muted-foreground">Payment is confirmed. Update the order when this fulfillment step is complete.</p>
                                <Form action={base + '/orders/' + order.id + '/status'} method="patch" className="space-y-3">
                                    <input type="hidden" name="status" value={order.next_status} />
                                    {order.next_status === 'shipped' ? (
                                        <>
                                            <label className="block text-sm font-medium" htmlFor="tracking-number">
                                                Tracking number
                                            </label>
                                            <input
                                                id="tracking-number"
                                                name="tracking_number"
                                                required
                                                maxLength={100}
                                                defaultValue={order.shipping.tracking_number ?? ''}
                                                placeholder="Enter the courier tracking number"
                                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                            />
                                            <label className="block text-sm font-medium" htmlFor="tracking-url">
                                                Courier tracking URL (optional)
                                            </label>
                                            <input
                                                id="tracking-url"
                                                name="tracking_url"
                                                type="url"
                                                maxLength={2048}
                                                defaultValue={order.shipping.tracking_url ?? ''}
                                                placeholder="https://courier.example/track"
                                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                            />
                                        </>
                                    ) : null}
                                    <label className="block text-sm font-medium" htmlFor="status-note">
                                        {order.next_status === 'delivered' ? 'Delivery confirmation (required)' : 'Note (optional)'}
                                    </label>
                                    <textarea
                                        id="status-note"
                                        name="note"
                                        rows={3}
                                        maxLength={1000}
                                        required={order.next_status === 'delivered'}
                                        placeholder={order.next_status === 'delivered' ? 'Confirm how receipt was verified' : 'Add fulfillment details'}
                                        className="w-full rounded-md border bg-background p-3 text-sm"
                                    />
                                    <Button type="submit" className="w-full">
                                        Mark as {title(order.next_status)}
                                    </Button>
                                </Form>
                            </section>
                        ) : null}

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Shipment booking</h2>
                            <p className="text-sm">Booking status: <span className="font-medium">{title(order.shipping.booking_status)}</span></p>
                            {order.shipping.mode ? <p className="mt-1 text-sm">Mode: <span className="font-medium">{title(order.shipping.mode)}</span></p> : null}
                            {order.shipping.booking_reference ? <p className="mt-1 break-all text-sm">Booking reference: <span className="font-medium">{order.shipping.booking_reference}</span></p> : null}
                            {order.shipping.booked_at ? <p className="mt-1 text-xs text-muted-foreground">Booked: {new Date(order.shipping.booked_at).toLocaleString('id-ID')}</p> : null}
                            {order.shipping.mode === 'simulation' ? <p className="mt-2 rounded-md bg-amber-500/10 p-2 text-xs text-amber-800">This is a simulated shipment. This reference is not a real courier AWB and must not be handed to a courier.</p> : null}
                            {order.shipping.can_simulate_booking && order.status === 'processing' && order.payment_status === 'paid' && order.shipping.booking_status !== 'booked' ? (
                                <Form action={base + '/orders/' + order.id + '/shipment/simulate'} method="post" className="mt-3">
                                    <Button type="submit" variant="outline" className="w-full">Create simulated shipment</Button>
                                </Form>
                            ) : null}
                        </section>

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Courier handover</h2>
                            {order.shipping.handed_over_at ? (
                                <div className="space-y-1 text-sm">
                                    <Badge>Handover confirmed</Badge>
                                    <p>Method: {title(order.shipping.handover_method ?? '—')}</p>
                                    {order.shipping.handover_recipient ? <p>Received by: {order.shipping.handover_recipient}</p> : null}
                                    {order.shipping.handover_reference ? <p>Receipt/reference: {order.shipping.handover_reference}</p> : null}
                                    {order.shipping.handover_notes ? <p>Notes: {order.shipping.handover_notes}</p> : null}
                                    <p className="text-xs text-muted-foreground">{new Date(order.shipping.handed_over_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })}</p>
                                </div>
                            ) : order.shipping.can_confirm_handover ? (
                                <Form action={base + '/orders/' + order.id + '/shipment/handover'} method="post" className="space-y-3">
                                    <p className="text-sm text-muted-foreground">Confirm this only after the package has physically been handed to the courier. Booking alone does not mean the courier has received the package.</p>
                                    <label className="block text-sm font-medium" htmlFor="handover-method">Handover method</label>
                                    <select id="handover-method" name="shipping_handover_method" required defaultValue={order.shipping.mode === 'simulation' ? 'simulation' : 'pickup'} className="h-10 w-full rounded-md border bg-background px-3 text-sm">
                                        <option value="pickup">Courier pickup at store</option>
                                        <option value="drop_off">Store drop-off at courier branch</option>
                                        {order.shipping.mode === 'simulation' && order.shipping.can_simulate_handover ? <option value="simulation">Development simulation (not a real handover)</option> : null}
                                    </select>
                                    <label className="block text-sm font-medium" htmlFor="handover-tracking">Tracking number / shipment reference</label>
                                    <input id="handover-tracking" name="tracking_number" required maxLength={100} defaultValue={order.shipping.tracking_number ?? ''} placeholder="Enter actual AWB or simulated reference" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <label className="block text-sm font-medium" htmlFor="handover-tracking-url">Courier tracking URL (optional)</label>
                                    <input id="handover-tracking-url" name="tracking_url" type="url" maxLength={2048} defaultValue={order.shipping.tracking_url ?? ''} placeholder="https://courier.example/track" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <label className="block text-sm font-medium" htmlFor="handover-recipient">Courier staff / receiving officer (optional)</label>
                                    <input id="handover-recipient" name="shipping_handover_recipient" maxLength={120} placeholder="Name of recipient" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <label className="block text-sm font-medium" htmlFor="handover-reference">Handover receipt/reference (optional)</label>
                                    <input id="handover-reference" name="shipping_handover_reference" maxLength={100} placeholder="Pickup receipt or drop-off reference" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <label className="block text-sm font-medium" htmlFor="handover-notes">Handover notes (optional)</label>
                                    <textarea id="handover-notes" name="shipping_handover_notes" rows={2} maxLength={2000} placeholder="Additional handover details" className="w-full rounded-md border bg-background p-3 text-sm" />
                                    <Button type="submit" className="w-full">Confirm package handover</Button>
                                </Form>
                            ) : (
                                <p className="text-sm text-muted-foreground">Complete preparation and record a shipment reference before confirming handover.</p>
                            )}
                            {order.shipping.handover_method === 'simulation' ? <p className="mt-3 rounded-md bg-amber-500/10 p-2 text-xs text-amber-800">Development simulation only. No real courier received this package and no live tracking request is made.</p> : null}
                        </section>

                        {order.shipping.mode === 'simulation' && order.shipping.handover_method === 'simulation' ? (
                            <section className="rounded-xl border border-amber-300 p-4">
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="font-semibold">Simulasi proses ekspedisi</h2>
                                    <Badge variant="secondary">SIMULASI</Badge>
                                </div>
                                <p className="mb-3 text-sm text-muted-foreground">Majukan satu tahap setiap kali untuk mensimulasikan perjalanan paket. Tidak ada API ekspedisi atau kurir sungguhan yang dipanggil.</p>
                                {order.shipping.simulation_events.length ? (
                                    <ol className="mb-4 space-y-3 border-l-2 border-amber-200 pl-4">
                                        {order.shipping.simulation_events.map((event) => (
                                            <li key={event.event_key}>
                                                <p className="text-sm font-medium">{event.description}</p>
                                                <p className="text-xs text-muted-foreground">{event.occurred_at ? new Date(event.occurred_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) : '—'}</p>
                                            </li>
                                        ))}
                                    </ol>
                                ) : <p className="mb-3 text-sm text-muted-foreground">Belum ada peristiwa ekspedisi yang disimulasikan.</p>}
                                {order.shipping.can_advance_simulation && order.shipping.simulation_next_step ? (
                                    <Form action={base + '/orders/' + order.id + '/shipment/simulation/advance'} method="post">
                                        <Button type="submit" className="w-full">Jalankan tahap berikutnya</Button>
                                    </Form>
                                ) : order.shipping.simulation_events.some((event) => event.event_key === 'out_for_delivery') ? (
                                    <p className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-800">Paket sedang diantarkan. Customer dapat mengonfirmasi penerimaan melalui halaman tracking.</p>
                                ) : (
                                    <p className="text-sm text-muted-foreground">Simulasi belum dapat dijalankan.</p>
                                )}
                            </section>
                        ) : null}

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Customer</h2>
                            <p className="font-medium">{order.customer.name}</p>
                            <p className="text-sm text-muted-foreground">{order.customer.email}</p>
                            <p className="text-sm text-muted-foreground">{order.customer.phone}</p>
                            {order.customer_note ? <p className="mt-3 border-t pt-3 text-sm">Note: {order.customer_note}</p> : null}
                        </section>

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Shipping</h2>
                            <p className="text-sm">{address}</p>
                            {order.shipping.destination_label ? <p className="mt-1 text-sm text-muted-foreground">{order.shipping.destination_label}</p> : null}
                            <p className="mt-2 text-sm text-muted-foreground">{[order.shipping.provider, order.shipping.courier, order.shipping.service].filter(Boolean).join(' · ') || 'Shipping service not recorded'}</p>
                            <p className="mt-2 text-sm">
                                Courier estimate: <span className="font-medium">{order.shipping.etd || 'Not provided'}</span>
                            </p>
                            <p className="mt-1 text-sm">
                                Estimated arrival: <span className="font-medium">
                                    {order.shipping.estimated_delivery_start_at && order.shipping.estimated_delivery_end_at
                                        ? deliveryDate(order.shipping.estimated_delivery_start_at) + ' – ' + deliveryDate(order.shipping.estimated_delivery_end_at)
                                        : order.status === 'shipped' ? 'Courier estimate unavailable' : 'Calculated when the order is marked shipped'}
                                </span>
                            </p>
                            <p className="mt-3 text-sm">
                                Tracking number: <span className="font-medium">{order.shipping.tracking_number ?? 'Not assigned'}</span>
                            </p>
                            {order.shipping.tracking_url ? (
                                <a href={order.shipping.tracking_url} target="_blank" rel="noreferrer" className="mt-2 inline-flex text-sm text-blue-700 underline">
                                    Open courier tracking
                                </a>
                            ) : null}
                            <a href={order.shipping.customer_tracking_url} target="_blank" rel="noreferrer" className="mt-2 inline-flex text-sm text-blue-700 underline">
                                Open customer tracking page
                            </a>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Shipped: {order.shipping.shipped_at ? new Date(order.shipping.shipped_at).toLocaleString('en-US') : '—'} · Delivered:{' '}
                                {order.shipping.delivered_at ? new Date(order.shipping.delivered_at).toLocaleString('en-US') : '—'}
                            </p>
                        </section>

                        <section className="rounded-xl border p-4">
                            <div className="mb-3 flex items-center gap-2">
                                <Bell className="h-4 w-4 text-muted-foreground" />
                                <h2 className="font-semibold">Notification delivery</h2>
                            </div>
                            {order.notifications.some((delivery) => delivery.retryable) ? (
                                <Form action={base + '/orders/' + order.id + '/notifications/retry'} method="post" className="mb-3">
                                    <Button type="submit" size="sm" variant="outline">
                                        <RefreshCw className="mr-2 h-4 w-4" /> Retry failed jobs
                                    </Button>
                                </Form>
                            ) : null}
                            {order.notifications.length ? (
                                <div className="space-y-4">
                                    {order.notifications.map((delivery) => (
                                        <div key={delivery.id} className="space-y-2 border-t pt-3 first:border-0 first:pt-0">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="font-medium capitalize">
                                                    {delivery.channel} · {delivery.provider ?? 'No provider'}
                                                </p>
                                                <Badge variant={delivery.status === 'failed' ? 'destructive' : delivery.status === 'queued' || delivery.status === 'sending' ? 'secondary' : 'default'}>
                                                    {title(delivery.status)}
                                                </Badge>
                                            </div>
                                            <p className="break-all text-sm text-muted-foreground">To: {delivery.recipient}</p>
                                            <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                {(
                                                    [
                                                        ['Queued', delivery.queued_at],
                                                        ['Sent', delivery.sent_at],
                                                        ['Delivered', delivery.delivered_at],
                                                        ['Read', delivery.read_at],
                                                        ['Failed', delivery.failed_at],
                                                    ] as [string, string | null][]
                                                )
                                                    .filter(([, value]) => value)
                                                    .map(([label, value]) => (
                                                        <div key={label}>
                                                            <dt>{label}</dt>
                                                            <dd>{value ? new Date(value).toLocaleString('en-US') : '—'}</dd>
                                                        </div>
                                                    ))}
                                            </dl>
                                            {delivery.provider_message_id ? <p className="break-all text-xs text-muted-foreground">Provider ID: {delivery.provider_message_id}</p> : null}
                                            {delivery.last_error ? <p className="rounded-md bg-destructive/10 p-2 text-xs text-destructive">{delivery.last_error}</p> : null}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">No payment notifications have been queued for this order.</p>
                            )}
                        </section>

                        <section className="rounded-xl border p-4">
                            <h2 className="mb-3 font-semibold">Payments</h2>
                            {order.payments.length ? (
                                <div className="space-y-3">
                                    {order.payments.map((payment) => (
                                        <div key={payment.id} className="border-t pt-3 first:border-0 first:pt-0">
                                            <p className="font-medium">
                                                {payment.gateway} · {title(payment.status)}
                                            </p>
                                            <p className="text-sm text-muted-foreground">{money(payment.amount, payment.currency)}</p>
                                            <p className="text-xs text-muted-foreground">{payment.created_at ? new Date(payment.created_at).toLocaleString('en-US') : '—'}</p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">No payment transaction recorded.</p>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </>
    );
}

StoreOrderShow.layout = (props: { team: { name: string; slug: string }; store: { name: string; id: number }; order: { order_number: string; id: number } }) => ({
    breadcrumbs: [
        { title: 'Teams', href: '/settings/teams' },
        { title: props.team.name, href: '/settings/teams/' + props.team.slug },
        {
            title: 'Stores',
            href: '/settings/teams/' + props.team.slug + '/stores',
        },
        {
            title: props.store.name,
            href: '/settings/teams/' + props.team.slug + '/stores/' + props.store.id,
        },
        {
            title: 'Orders',
            href: '/settings/teams/' + props.team.slug + '/stores/' + props.store.id + '/orders',
        },
        {
            title: props.order.order_number,
            href: '/settings/teams/' + props.team.slug + '/stores/' + props.store.id + '/orders/' + props.order.id,
        },
    ],
});
