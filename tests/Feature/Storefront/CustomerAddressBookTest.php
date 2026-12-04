<?php

namespace Tests\Feature\Storefront;

use App\Models\Customer;
use App\Models\Store;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAddressBookTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_add_multiple_addresses_and_keep_only_one_default(): void
    {
        [$store, $customer] = $this->storeAndCustomer();

        $this->actingAs($customer, 'customer')->post('http://shop.localhost/account/addresses', $this->addressData([
            'label' => 'Rumah',
            'type' => 'home',
            'is_default' => true,
        ]))->assertRedirect();

        $home = $customer->addresses()->where('label', 'Rumah')->firstOrFail();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'phone' => '08123456789',
            'shipping_address' => 'Jl. Merdeka No. 1',
            'shipping_city' => 'Banyumas',
            'shipping_province' => 'Jawa Tengah',
            'shipping_postal_code' => '53191',
        ]);

        $this->post('http://shop.localhost/account/addresses', $this->addressData([
            'label' => 'Kantor',
            'type' => 'office',
            'is_default' => true,
            'address' => 'Gedung Kantor Lt. 3',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
        ]))->assertRedirect();

        $this->assertDatabaseHas('customer_addresses', ['id' => $home->id, 'is_default' => false]);
        $office = $customer->addresses()->where('label', 'Kantor')->firstOrFail();
        $this->assertTrue($office->is_default);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'shipping_address' => 'Gedung Kantor Lt. 3',
            'shipping_city' => 'Jakarta Selatan',
            'shipping_province' => 'DKI Jakarta',
        ]);

        $this->put('http://shop.localhost/account/addresses/'.$home->id.'/default')->assertRedirect();
        $this->assertDatabaseHas('customer_addresses', ['id' => $home->id, 'is_default' => true]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $office->id, 'is_default' => false]);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'shipping_address' => 'Jl. Merdeka No. 1',
            'shipping_city' => 'Banyumas',
        ]);
    }

    public function test_customer_can_edit_default_address_and_changes_are_persisted(): void
    {
        [$store, $customer] = $this->storeAndCustomer();
        $address = $customer->addresses()->create($this->addressData([
            'store_id' => $store->id,
            'label' => 'Home',
            'type' => 'home',
            'is_default' => true,
        ]));

        $updated = $this->addressData([
            'label' => 'Updated Home',
            'type' => 'home',
            'recipient_name' => 'Updated Recipient',
            'phone' => '081299998888',
            'address' => 'Jl. Baru No. 10',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'is_default' => true,
        ]);

        $this->actingAs($customer, 'customer')
            ->patch('http://shop.localhost/account/addresses/'.$address->id, $updated)
            ->assertRedirect();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'phone' => '081299998888',
            'shipping_address' => 'Jl. Baru No. 10',
            'shipping_city' => 'Bandung',
            'shipping_province' => 'Jawa Barat',
            'shipping_postal_code' => '40111',
        ]);
        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'label' => 'Updated Home',
            'recipient_name' => 'Updated Recipient',
            'phone' => '081299998888',
            'address' => 'Jl. Baru No. 10',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'is_default' => true,
        ]);
    }

    public function test_deleting_default_address_promotes_another_saved_address(): void
    {
        [$store, $customer] = $this->storeAndCustomer();
        $home = $customer->addresses()->create($this->addressData(['store_id' => $store->id, 'label' => 'Rumah', 'type' => 'home', 'is_default' => true]));
        $office = $customer->addresses()->create($this->addressData(['store_id' => $store->id, 'label' => 'Kantor', 'type' => 'office']));

        $this->actingAs($customer, 'customer')
            ->delete('http://shop.localhost/account/addresses/'.$home->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('customer_addresses', ['id' => $home->id]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $office->id, 'is_default' => true]);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'phone' => '08123456789',
            'shipping_address' => 'Jl. Merdeka No. 1',
            'shipping_city' => 'Banyumas',
            'shipping_province' => 'Jawa Tengah',
        ]);
    }

    public function test_customer_cannot_delete_another_customers_address(): void
    {
        [$store, $customer] = $this->storeAndCustomer();
        $other = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Other Customer',
            'email' => 'other@example.com',
            'password' => 'StrongPassword123!',
        ]);
        $address = $other->addresses()->create($this->addressData(['store_id' => $store->id]));

        $this->actingAs($customer, 'customer')
            ->delete('http://shop.localhost/account/addresses/'.$address->id)
            ->assertNotFound();
    }

    /** @return array{0: Store, 1: Customer} */
    private function storeAndCustomer(): array
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create(['name' => 'Shop', 'slug' => 'shop', 'status' => 'active']);
        $store->domains()->create([
            'domain' => 'shop.localhost',
            'type' => 'custom',
            'status' => 'active',
            'is_primary' => true,
            'verified_at' => now(),
        ]);
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Customer',
            'email' => 'customer@example.com',
            'password' => 'StrongPassword123!',
            'phone' => '08123456789',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        return [$store, $customer];
    }

    /** @return array<string, mixed> */
    private function addressData(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Alamat utama',
            'type' => 'home',
            'recipient_name' => 'Customer',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka No. 1',
            'city' => 'Banyumas',
            'province' => 'Jawa Tengah',
            'postal_code' => '53191',
        ], $overrides);
    }
}
