<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-merchant provider credentials (stage 5).
 *
 * One row per store. Secret columns hold Laravel-encrypted values (the
 * `encrypted` cast on StoreCredential), never plaintext. Every column is
 * nullable: a store that has not filled a credential group in keeps using
 * the platform-wide .env credentials as an explicit fallback, which the
 * merchant UI and dashboard warning call out so nobody mistakes platform
 * settlement/balance for the merchant's own account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();

            // Midtrans (settlement goes to this merchant account when set).
            $table->text('midtrans_server_key')->nullable();
            $table->text('midtrans_client_key')->nullable();
            $table->text('midtrans_signature_secret_key')->nullable();
            $table->boolean('midtrans_production')->nullable();

            // RajaOngkir shipping-cost (rate quoting) API key.
            $table->text('rajaongkir_api_key')->nullable();

            // Komerce Shipping Delivery (fulfillment) API key + the shared
            // secret embedded in this store's webhook URL path.
            $table->text('komerce_api_key')->nullable();
            $table->text('komerce_webhook_secret')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_credentials');
    }
};
