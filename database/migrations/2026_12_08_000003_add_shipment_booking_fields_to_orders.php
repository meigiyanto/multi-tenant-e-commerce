<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('shipping_booking_status', 24)->default('not_booked')->after('shipping_weight_grams');
            $table->string('shipping_mode', 20)->nullable()->after('shipping_booking_status');
            $table->string('shipping_booking_reference', 100)->nullable()->after('shipping_mode');
            $table->timestamp('shipping_booked_at')->nullable()->after('shipping_booking_reference');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['shipping_booking_status', 'shipping_mode', 'shipping_booking_reference', 'shipping_booked_at']);
        });
    }
};
