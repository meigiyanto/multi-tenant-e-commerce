<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 4a of courier aggregator integration: schema only. Shipments gain
 * the provider bookkeeping columns a booking driver will fill (all nullable
 * so manual shipments keep working untouched), and shipment_events stores
 * the tracking history reported by the provider. No booking happens yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('provider', 40)->nullable()->after('order_id');
            $table->string('provider_order_no', 100)->nullable()->after('provider');
            $table->text('label_url')->nullable()->after('tracking_url');
            $table->string('provider_status', 60)->nullable()->after('status');
            $table->timestamp('booked_at')->nullable()->after('provider_status');
            $table->timestamp('pickup_scheduled_at')->nullable()->after('booked_at');
            $table->timestamp('cancelled_at')->nullable()->after('delivered_at');

            // One provider order per shipment; manual shipments have both
            // columns null, which MariaDB unique indexes allow repeatedly.
            $table->unique(['provider', 'provider_order_no']);
            $table->index(['store_id', 'provider_status']);
        });

        Schema::create('shipment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shipment_id');
            $table->string('status', 60);
            $table->string('description', 500)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            // Same composite tenant integrity as shipments: an event can
            // never point at another store's order or shipment.
            $table->foreign(['store_id', 'order_id'])
                ->references(['store_id', 'id'])
                ->on('orders')
                ->cascadeOnDelete();
            $table->foreign(['store_id', 'shipment_id'])
                ->references(['store_id', 'id'])
                ->on('shipments')
                ->cascadeOnDelete();
            $table->unique(['store_id', 'id']);
            $table->index(['shipment_id', 'occurred_at']);
            $table->index(['store_id', 'status', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');

        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropUnique(['provider', 'provider_order_no']);
            $table->dropIndex(['store_id', 'provider_status']);
            $table->dropColumn([
                'provider', 'provider_order_no', 'label_url', 'provider_status',
                'booked_at', 'pickup_scheduled_at', 'cancelled_at',
            ]);
        });
    }
};
