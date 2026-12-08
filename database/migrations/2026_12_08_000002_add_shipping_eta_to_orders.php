<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('shipping_etd', 40)->nullable()->after('shipping_weight_grams');
            $table->timestamp('estimated_delivery_start_at')->nullable()->after('shipped_at');
            $table->timestamp('estimated_delivery_end_at')->nullable()->after('estimated_delivery_start_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'shipping_etd',
                'estimated_delivery_start_at',
                'estimated_delivery_end_at',
            ]);
        });
    }
};
