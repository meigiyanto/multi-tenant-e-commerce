<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_wishlists', function (Blueprint $table): void {
            $table->dropForeign('customer_wishlists_customer_id_foreign');
            $table->dropForeign('customer_wishlists_product_id_foreign');
            $table->foreign(['store_id', 'customer_id'], 'customer_wishlists_store_customer_fk')
                ->references(['store_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['store_id', 'product_id'], 'customer_wishlists_store_product_fk')
                ->references(['store_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->dropForeign('product_reviews_customer_id_foreign');
            $table->dropForeign('product_reviews_product_id_foreign');
            $table->dropForeign('product_reviews_order_id_foreign');
            $table->foreign(['store_id', 'customer_id'], 'product_reviews_store_customer_fk')
                ->references(['store_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['store_id', 'product_id'], 'product_reviews_store_product_fk')
                ->references(['store_id', 'id'])->on('products')->cascadeOnDelete();
            $table->foreign(['store_id', 'order_id', 'customer_id'], 'product_reviews_store_order_customer_fk')
                ->references(['store_id', 'id', 'customer_id'])->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->dropForeign('product_reviews_store_order_customer_fk');
            $table->dropForeign('product_reviews_store_product_fk');
            $table->dropForeign('product_reviews_store_customer_fk');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });

        Schema::table('customer_wishlists', function (Blueprint $table): void {
            $table->dropForeign('customer_wishlists_store_product_fk');
            $table->dropForeign('customer_wishlists_store_customer_fk');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
    }
};
