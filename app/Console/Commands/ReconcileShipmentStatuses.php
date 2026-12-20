<?php

namespace App\Console\Commands;

use App\Services\Shipping\ShipmentStatusSyncService;
use Illuminate\Console\Command;

class ReconcileShipmentStatuses extends Command
{
    protected $signature = 'shipments:reconcile-status';

    protected $description = 'Reconcile non-terminal provider shipments with the courier tracking API';

    public function handle(ShipmentStatusSyncService $sync): int
    {
        $this->info('Reconciling provider shipment statuses...');

        $count = $sync->reconcileProviderShipments();

        $this->info("Reconciliation completed. Shipments advanced: {$count}.");

        return self::SUCCESS;
    }
}
