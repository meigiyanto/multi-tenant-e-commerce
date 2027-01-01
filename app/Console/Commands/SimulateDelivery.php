<?php

namespace App\Console\Commands;

use App\Services\Shipping\DeliverySimulationService;
use Illuminate\Console\Command;

/**
 * SIMULASI/DUMMY: walk a demo order through the full delivery chain
 * (booking AWB -> pickup -> in transit -> out for delivery ->
 * delivered with POD) through the real webhook path. Local/testing
 * only; never runs in production and needs no courier API key.
 */
class SimulateDelivery extends Command
{
    protected $signature = 'shipping:simulate-delivery
        {--step= : Jalankan satu langkah: booking|pickup|transit|out_for_delivery|delivered}
        {--all : Jalankan semua langkah sampai delivered}
        {--fresh : Buat pesanan simulasi baru}';

    protected $description = 'SIMULASI/DUMMY rantai pengiriman lengkap sampai POD lewat jalur webhook';

    public function handle(DeliverySimulationService $simulation): int
    {
        if (app()->environment('production')) {
            $this->error('Simulasi pengiriman dilarang di production.');

            return self::FAILURE;
        }

        $order = $simulation->ensureDemoOrder((bool) $this->option('fresh'));
        $this->warn('SIMULASI/DUMMY — bukan kurir asli, bukan pesanan asli.');
        $this->info('Pesanan: '.$order->order_number.' (status '.$order->status.', pembayaran '.$order->payment_status.')');

        $steps = $this->option('all')
            ? array_keys(DeliverySimulationService::STEPS)
            : [($this->option('step') ?: $simulation->nextStep($order))];

        foreach ($steps as $step) {
            if ($step === null) {
                $this->info('Rantai sudah selesai. Jalankan dengan --fresh untuk pesanan simulasi baru.');

                return self::SUCCESS;
            }

            try {
                $result = $simulation->runStep($order, (string) $step);
            } catch (\Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $shipment = $result['shipment'];
            $this->line(sprintf(
                '[%s] shipment=%s order=%s AWB=%s',
                $step,
                $shipment->status,
                $result['order']->status,
                $shipment->tracking_number,
            ));

            if ($step === 'delivered') {
                $this->info('POD tercatat: diterima oleh '.$shipment->pod_receiver_name
                    .' pada '.$shipment->pod_received_at
                    .' — '.$shipment->pod_note);
                $this->info('Masa komplain sampai: '.$result['order']->complaint_until);
                $this->info('Customer dapat menekan "Pesanan diterima" di halaman akun > pesanan.');
            }
        }

        $this->line('Timeline peristiwa:');
        $shipment = $simulation->simulationShipment($order->refresh());
        foreach ($shipment?->events ?? [] as $event) {
            $this->line('  '.$event->occurred_at.'  '.$event->status.'  '.$event->description);
        }

        return self::SUCCESS;
    }
}
