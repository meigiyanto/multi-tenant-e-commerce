<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CustomerDemoSeeder extends Seeder
{
    private const CUSTOMERS = [
        ['name' => 'Andi Pratama', 'email' => 'andi.pratama.demo@nuvora.test', 'phone' => '081234560101', 'address_phone' => '081234560101', 'address' => 'Jl. Melati No. 12, RT 02/RW 04, Kelurahan Sukamaju', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40123'],
        ['name' => 'Siti Rahmawati', 'email' => 'siti.rahmawati.demo@nuvora.test', 'phone' => '081234560102', 'address_phone' => '081234560102', 'address' => 'Jl. Kenanga No. 8, RT 03/RW 01, Kelurahan Cibiru', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40615'],
        ['name' => 'Budi Santoso', 'email' => 'budi.santoso.demo@nuvora.test', 'phone' => '081234560103', 'address_phone' => '081234560103', 'address' => 'Perumahan Griya Asri Blok B2 No. 5, Kelurahan Sukamaju', 'city' => 'Bogor', 'province' => 'Jawa Barat', 'postal_code' => '16111'],
        ['name' => 'Dewi Anggraini', 'email' => 'dewi.anggraini.demo@nuvora.test', 'phone' => '081234560104', 'address_phone' => '081234560104', 'address' => 'Jl. Ahmad Yani No. 27, RT 01/RW 06, Kelurahan Kertajaya', 'city' => 'Surabaya', 'province' => 'Jawa Timur', 'postal_code' => '60282'],
        ['name' => 'Rizky Maulana', 'email' => 'rizky.maulana.demo@nuvora.test', 'phone' => '081234560105', 'address_phone' => '081234560105', 'address' => 'Jl. Pahlawan No. 19, RT 04/RW 02, Kelurahan Citarum', 'city' => 'Semarang', 'province' => 'Jawa Tengah', 'postal_code' => '50241'],
    ];

    public function run(): void
    {
        $store = Store::query()->where(function ($query): void {
            $query->where('name', 'Nuvora')->orWhere('slug', 'nuvora')->orWhere('slug', 'like', 'nuvora-%');
        })->orderByRaw("CASE WHEN slug = 'nuvora' THEN 0 WHEN name = 'Nuvora' THEN 1 ELSE 2 END")->first();

        if ($store === null) {
            $this->command?->warn('Demo customers were not seeded: the Nuvora store could not be found.');
            return;
        }

        DB::transaction(function () use ($store): void {
            foreach (self::CUSTOMERS as $data) {
                $customer = Customer::query()->updateOrCreate(
                    ['store_id' => $store->id, 'email' => $data['email']],
                    [
                        'name' => $data['name'],
                        'phone' => $data['phone'],
                        'password' => 'DemoCustomer2026!',
                    ],
                );

                if ($customer->email_verified_at === null) {
                    $customer->forceFill(['email_verified_at' => now()])->save();
                }

                $address = CustomerAddress::query()->firstOrNew([
                    'store_id' => $store->id,
                    'customer_id' => $customer->id,
                    'label' => 'Rumah',
                ]);
                $address->fill([
                    'type' => 'home',
                    'recipient_name' => $data['name'],
                    'phone' => $data['address_phone'],
                    'address' => $data['address'],
                    'city' => $data['city'],
                    'province' => $data['province'],
                    'postal_code' => $data['postal_code'],
                    'is_default' => $address->exists ? $address->is_default : ! $customer->addresses()->where('is_default', true)->exists(),
                ]);
                $address->save();
            }
        });

        $this->command?->info('Five Nuvora demo customers and their home addresses are ready. Password: DemoCustomer2026!');
    }
}
