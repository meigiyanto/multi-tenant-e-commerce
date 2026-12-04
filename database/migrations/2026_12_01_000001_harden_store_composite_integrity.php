<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->unique(['store_id', 'product_id', 'id'], 'product_variants_store_product_id_id_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropForeign(['store_id', 'product_variant_id']);
            $table->foreign(['store_id', 'product_id', 'product_variant_id'], 'order_items_store_product_variant_fk')
                ->references(['store_id', 'product_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
        });

        Schema::table('inventories', function (Blueprint $table): void {
            $table->unique(['store_id', 'id', 'product_variant_id'], 'inventories_store_id_variant_unique');
        });

        Schema::table('inventory_reservations', function (Blueprint $table): void {
            $table->dropForeign(['store_id', 'inventory_id']);
            $table->dropForeign(['store_id', 'product_variant_id']);
            $table->foreign(['store_id', 'inventory_id', 'product_variant_id'], 'inventory_reservations_inventory_variant_fk')
                ->references(['store_id', 'id', 'product_variant_id'])
                ->on('inventories')
                ->cascadeOnDelete();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unique(['store_id', 'id', 'customer_id'], 'orders_store_id_customer_unique');
        });

        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->unique(['store_id', 'order_id', 'id'], 'payment_transactions_store_order_id_unique');
        });

        Schema::table('refund_requests', function (Blueprint $table): void {
            $table->dropForeign(['payment_transaction_id']);
            $table->dropForeign(['store_id', 'order_id']);
            $table->dropForeign(['store_id', 'customer_id']);
            $table->foreign(['store_id', 'order_id', 'customer_id'], 'refund_requests_order_customer_fk')
                ->references(['store_id', 'id', 'customer_id'])
                ->on('orders')
                ->cascadeOnDelete();
            $table->foreign(['store_id', 'order_id', 'payment_transaction_id'], 'refund_requests_order_payment_fk')
                ->references(['store_id', 'order_id', 'id'])
                ->on('payment_transactions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('refund_requests', function (Blueprint $table): void {
            $table->dropForeign(['store_id', 'order_id', 'payment_transaction_id']);
            $table->dropForeign(['store_id', 'order_id', 'customer_id']);
            $table->foreign(['store_id', 'order_id'])->references(['store_id', 'id'])
                ->on('orders')->cascadeOnDelete();
            $table->foreign(['store_id', 'customer_id'])->references(['store_id', 'id'])
                ->on('customers')->cascadeOnDelete();
            $table->foreign(['payment_transaction_id'])->references(['id'])
                ->on('payment_transactions')->restrictOnDelete();
        });

        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->dropUnique('payment_transactions_store_order_id_unique');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_store_id_customer_unique');
        });

        Schema::table('inventory_reservations', function (Blueprint $table): void {
            $table->dropForeign(['store_id', 'inventory_id', 'product_variant_id']);
            $table->foreign(['store_id', 'inventory_id'])->references(['store_id', 'id'])
                ->on('inventories')->cascadeOnDelete();
            $table->foreign(['store_id', 'product_variant_id'])->references(['store_id', 'id'])
                ->on('product_variants')->cascadeOnDelete();
        });

        Schema::table('inventories', function (Blueprint $table): void {
            $table->dropUnique('inventories_store_id_variant_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropForeign(['store_id', 'product_id', 'product_variant_id']);
            $table->foreign(['store_id', 'product_variant_id'])->references(['store_id', 'id'])
                ->on('product_variants')->restrictOnDelete();
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropUnique('product_variants_store_product_id_id_unique');
        });
    }
};
