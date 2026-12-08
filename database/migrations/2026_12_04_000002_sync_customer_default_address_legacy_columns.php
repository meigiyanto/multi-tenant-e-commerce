<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('customer_addresses')
            ->where('is_default', true)
            ->orderBy('id')
            ->chunkById(100, function ($addresses): void {
                foreach ($addresses as $address) {
                    DB::table('customers')
                        ->where('id', $address->customer_id)
                        ->where('store_id', $address->store_id)
                        ->update([
                            'phone' => $address->phone,
                            'shipping_address' => $address->address,
                            'shipping_city' => $address->city,
                            'shipping_province' => $address->province,
                            'shipping_postal_code' => $address->postal_code,
                        ]);
                }
            });
    }

    public function down(): void
    {
        // Keep synchronized customer data; reverting would risk deleting valid legacy profile data.
    }
};
