<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proof of delivery (POD) on shipments and customer receipt
 * confirmation on orders.
 *
 * POD is the courier's evidence that a parcel changed hands: receiver
 * name, when, an optional note and photo reference. The delivery
 * simulation (and any provider payload that carries POD fields) fills
 * these through the same webhook path as real provider statuses.
 * `complaint_until` is the end of the simple complaint window opened
 * when the order becomes delivered; `customer_confirmed_at` records
 * the customer's own "Pesanan diterima" confirmation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('pod_receiver_name', 150)->nullable()->after('delivered_at');
            $table->timestamp('pod_received_at')->nullable()->after('pod_receiver_name');
            $table->string('pod_note', 500)->nullable()->after('pod_received_at');
            $table->string('pod_photo_url')->nullable()->after('pod_note');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('customer_confirmed_at')->nullable()->after('delivered_at');
            $table->timestamp('complaint_until')->nullable()->after('customer_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropColumn([
                'pod_receiver_name', 'pod_received_at', 'pod_note', 'pod_photo_url',
            ]);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['customer_confirmed_at', 'complaint_until']);
        });
    }
};
