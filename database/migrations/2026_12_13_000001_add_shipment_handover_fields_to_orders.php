<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('shipping_handover_method', 20)->nullable()->after('shipping_booked_at');
            $table->string('shipping_handover_recipient', 120)->nullable()->after('shipping_handover_method');
            $table->string('shipping_handover_reference', 100)->nullable()->after('shipping_handover_recipient');
            $table->text('shipping_handover_notes')->nullable()->after('shipping_handover_reference');
            $table->timestamp('shipping_handed_over_at')->nullable()->after('shipping_handover_notes');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'shipping_handover_method', 'shipping_handover_recipient',
                'shipping_handover_reference', 'shipping_handover_notes', 'shipping_handed_over_at',
            ]);
        });
    }
};
