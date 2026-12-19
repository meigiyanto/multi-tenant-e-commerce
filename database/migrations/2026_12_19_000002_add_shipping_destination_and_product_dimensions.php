<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            // RajaOngkir domestic destination (subdistrict) chosen for this
            // address, verified against the provider when saved. Nullable so
            // addresses created before this column keep working; checkout
            // asks for a destination and stores it back.
            $table->unsignedBigInteger('shipping_destination_id')->nullable()->after('postal_code');
            $table->string('shipping_destination_label')->nullable()->after('shipping_destination_id');
        });

        Schema::table('products', function (Blueprint $table): void {
            // Package dimensions for volumetric shipping weight. Nullable:
            // products without dimensions keep actual-weight-only quotes.
            $table->unsignedInteger('length_cm')->nullable()->after('weight_grams');
            $table->unsignedInteger('width_cm')->nullable()->after('length_cm');
            $table->unsignedInteger('height_cm')->nullable()->after('width_cm');
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['shipping_destination_id', 'shipping_destination_label']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['length_cm', 'width_cm', 'height_cm']);
        });
    }
};
