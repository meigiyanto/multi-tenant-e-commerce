<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 4b: a Komerce booking exists before its AWB does. The Store Order
 * response only returns order_id/order_no; the airway bill is issued by the
 * Pickup Order response (data[].awb). A booked shipment therefore has no
 * tracking number until pickup is scheduled, so the column must be
 * nullable. Manual shipments still always carry the merchant-entered
 * tracking number (enforced by the manual flow validation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('tracking_number', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('tracking_number', 100)->nullable(false)->change();
        });
    }
};
