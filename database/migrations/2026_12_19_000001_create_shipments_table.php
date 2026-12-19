<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('courier', 40);
            $table->string('service', 80)->nullable();
            $table->string('tracking_number', 100);
            $table->text('tracking_url')->nullable();
            $table->string('status', 30)->default('shipped');
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign(['store_id', 'order_id'])
                ->references(['store_id', 'id'])
                ->on('orders')
                ->cascadeOnDelete();
            $table->unique(['store_id', 'id']);
            $table->index(['store_id', 'status', 'created_at']);
            $table->index(['order_id', 'created_at']);
            $table->index('tracking_number');
        });

        // Backfill one shipment for orders that were already marked as shipped
        // with a manually entered tracking number before this table existed, so
        // their tracking pages keep working from the new entity.
        DB::table('orders')
            ->whereNotNull('shipping_tracking_number')
            ->where('shipping_tracking_number', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($orders): void {
                $now = now();
                $rows = [];

                foreach ($orders as $order) {
                    $rows[] = [
                        'store_id' => $order->store_id,
                        'order_id' => $order->id,
                        'courier' => $order->shipping_courier ?: 'other',
                        'service' => $order->shipping_service,
                        'tracking_number' => $order->shipping_tracking_number,
                        'tracking_url' => $order->shipping_tracking_url,
                        'status' => $order->status === 'delivered' ? 'delivered' : 'shipped',
                        'shipped_at' => $order->shipped_at,
                        'delivered_at' => $order->delivered_at,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('shipments')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
