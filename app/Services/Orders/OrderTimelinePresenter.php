<?php

namespace App\Services\Orders;

use App\Models\Order;

class OrderTimelinePresenter
{
    /**
     * Build a customer-safe lifecycle view from persisted order, payment, shipment,
     * courier, and return records. Missing provider events are never fabricated.
     *
     * @param array<int, array{description: string, city?: string, occurred_at: string}> $courierEvents
     * @return array<string, mixed>
     */
    public function present(Order $order, array $courierEvents = []): array
    {
        $paidPayment = $order->paymentTransactions
            ->where('status', 'paid')
            ->sortByDesc(fn ($payment) => $payment->paid_at ?? $payment->created_at)
            ->first();
        $paidAt = $paidPayment?->paid_at?->toISOString();
        $paid = $order->payment_status === 'paid';
        $cancelled = in_array($order->status, ['cancelled', 'failed'], true)
            || in_array($order->payment_status, ['failed', 'expired', 'cancelled'], true);
        $shipped = filled($order->shipped_at) || in_array($order->status, ['shipped', 'delivered'], true);
        $delivered = filled($order->delivered_at) || $order->status === 'delivered';
        $booked = $order->shipping_booking_status === 'booked';
        $bookingRecorded = $booked || filled($order->shipping_tracking_number);
        $preparationStatus = $order->preparation_status ?? 'not_started';
        $simulationEvents = collect($courierEvents)->where('source', 'simulation');
        $carrierReachedDelivery = collect($courierEvents)->contains(fn (array $event): bool => ($event['status'] ?? null) === 'out_for_delivery');

        $milestones = [
            [
                'key' => 'placed',
                'title' => 'Pesanan dibuat',
                'description' => 'Customer berhasil membuat pesanan.',
                'state' => 'complete',
                'at' => $order->placed_at?->toISOString() ?? $order->created_at?->toISOString(),
            ],
            [
                'key' => 'received',
                'title' => 'Pesanan diterima toko',
                'description' => 'Pesanan tercatat pada sistem toko.',
                'state' => 'complete',
                'at' => $order->created_at?->toISOString(),
            ],
            [
                'key' => 'payment',
                'title' => $paid ? 'Pembayaran dikonfirmasi' : 'Menunggu pembayaran',
                'description' => $paid ? 'Pembayaran telah dikonfirmasi.' : ($cancelled ? 'Pembayaran tidak berhasil atau pesanan dibatalkan.' : 'Toko menunggu konfirmasi pembayaran.'),
                'state' => $paid ? 'complete' : ($cancelled ? 'cancelled' : 'current'),
                'at' => $paidAt,
            ],
            [
                'key' => 'preparing',
                'title' => 'Toko menyiapkan pesanan',
                'description' => match ($preparationStatus) {
                    'ready' => 'Pesanan sudah diperiksa, dikemas, dan siap diserahkan untuk pengiriman.',
                    'in_progress' => 'Toko sedang memeriksa produk dan menyiapkan paket.',
                    default => 'Toko akan memeriksa produk dan menyiapkan paket setelah pembayaran dikonfirmasi.',
                },
                'state' => $cancelled ? 'cancelled' : ($shipped || $bookingRecorded || $preparationStatus === 'ready' ? 'complete' : ($paid ? 'current' : 'upcoming')),
                'at' => $order->preparation_ready_at?->toISOString() ?? $order->preparation_started_at?->toISOString(),
            ],
            [
                'key' => 'booking',
                'title' => 'Pengiriman dibuat',
                'description' => $booked
                    ? ($order->shipping_mode === 'simulation' ? 'Booking simulasi dibuat; referensi ini bukan AWB kurir.' : 'Informasi booking pengiriman tersimpan.')
                    : (filled($order->shipping_tracking_number) ? 'Toko telah mencatat nomor resi secara manual; booking API belum dilakukan oleh Nuvora.' : 'Menunggu toko membuat booking pengiriman.'),
                'state' => $cancelled ? 'cancelled' : ($bookingRecorded ? 'complete' : 'upcoming'),
                'at' => $order->shipping_booked_at?->toISOString(),
            ],
            [
                'key' => 'handover',
                'title' => 'Paket diserahkan untuk pengiriman',
                'description' => $shipped
                    ? ($order->shipping_handover_method === 'simulation' ? 'Simulasi serah terima dicatat; paket tidak diserahkan kepada kurir sungguhan.' : (filled($order->shipping_handed_over_at) ? 'Toko mengonfirmasi paket telah diserahkan kepada kurir atau petugas ekspedisi.' : 'Status pengiriman tercatat, tetapi bukti serah terima belum direkam oleh Nuvora.'))
                    : 'Belum ada konfirmasi paket diserahkan untuk pengiriman.',
                'state' => $cancelled ? 'cancelled' : ($shipped ? 'complete' : 'upcoming'),
                'at' => $order->shipping_handed_over_at?->toISOString() ?? $order->shipped_at?->toISOString(),
            ],
            [
                'key' => 'carrier',
                'title' => 'Proses di ekspedisi',
                'description' => $simulationEvents->isNotEmpty()
                    ? 'Perkembangan proses ekspedisi simulasi. Tidak ada paket atau kurir sungguhan yang terlibat.'
                    : (count($courierEvents) > 0 ? 'Riwayat di bawah menampilkan pembaruan yang diterbitkan ekspedisi.' : 'Belum ada pembaruan manifest dari ekspedisi. Detail administrasi internal ekspedisi mungkin tidak tersedia melalui API.'),
                'state' => $delivered || $carrierReachedDelivery ? 'complete' : ($shipped ? 'current' : 'upcoming'),
                'at' => null,
            ],
            [
                'key' => 'delivery',
                'title' => 'Pengantaran ke customer',
                'description' => $delivered ? 'Customer telah mengonfirmasi paket diterima.' : ($carrierReachedDelivery ? 'Paket sedang diantarkan. Customer dapat mengonfirmasi setelah paket diterima.' : 'Menunggu proses pengantaran dan konfirmasi penerimaan.'),
                'state' => $delivered ? 'complete' : ($shipped ? 'current' : 'upcoming'),
                'at' => $order->delivered_at?->toISOString(),
            ],
        ];

        $refund = $order->refundRequests->sortByDesc('created_at')->first();

        return [
            'milestones' => $milestones,
            'courier_events' => array_values($courierEvents),
            'refund' => $refund ? [
                'status' => $refund->status,
                'reason' => $refund->reason,
                'created_at' => $refund->created_at?->toISOString(),
                'reviewed_at' => $refund->reviewed_at?->toISOString(),
                'return_status' => $refund->return_status,
                'return_received_at' => $refund->return_received_at?->toISOString(),
                'return_inspected_at' => $refund->return_inspected_at?->toISOString(),
                'return_notes' => $refund->return_notes,
                'resolved_at' => $refund->resolved_at?->toISOString(),
                'refund_reference' => $refund->refund_reference,
                'result_notes' => $refund->result_notes,
            ] : null,
        ];
    }
}
