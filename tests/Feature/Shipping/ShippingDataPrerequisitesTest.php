<?php

namespace Tests\Feature\Shipping;

use App\Contracts\Shipping\ShippingProvider;
use App\Enums\StoreStatus;
use App\Enums\TeamRole;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\Shipping\ShippingQuoteService;
use App\Services\Stores\StoreLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShippingDataPrerequisitesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ShippingProvider::class, new class implements ShippingProvider
        {
            public function searchDestinations(string $query): array
            {
                return [
                    ['id' => 31711, 'label' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110', 'city_name' => 'Jakarta Pusat', 'province_name' => 'DKI Jakarta', 'zip_code' => '10110'],
                    ['id' => 999, 'label' => 'Bandung, Jawa Barat 40111', 'city_name' => 'Bandung', 'province_name' => 'Jawa Barat', 'zip_code' => '40111'],
                ];
            }

            public function calculate(int $originId, int $destinationId, int $weightGrams, array $couriers): array
            {
                return [[
                    'courier' => 'jne', 'courier_name' => 'JNE', 'service' => 'REG',
                    'description' => 'Regular', 'amount' => 15000, 'etd' => '2-3',
                ]];
            }
        });
    }

    public function test_saved_address_stores_provider_verified_destination(): void
    {
        [$store, $customer] = $this->storeAndCustomer();

        $this->actingAs($customer, 'customer')->post('http://shop.localhost/account/addresses', [
            'label' => 'Rumah', 'type' => 'home', 'recipient_name' => 'Customer',
            'phone' => '08123456789', 'address' => 'Jl. Merdeka No. 1',
            'city' => 'Forged City', 'province' => 'Forged Province', 'postal_code' => '',
            'shipping_destination_id' => 31711,
            'shipping_destination_label' => 'Gambir forged label',
            'is_default' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'shipping_destination_id' => 31711,
            'shipping_destination_label' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110',
            'city' => 'Jakarta Pusat',
            'province' => 'DKI Jakarta',
            'postal_code' => '10110',
        ]);
    }

    public function test_address_destination_that_cannot_be_verified_is_rejected(): void
    {
        [$store, $customer] = $this->storeAndCustomer();

        $this->actingAs($customer, 'customer')->post('http://shop.localhost/account/addresses', [
            'label' => 'Rumah', 'type' => 'home', 'recipient_name' => 'Customer',
            'phone' => '08123456789', 'address' => 'Jl. Merdeka No. 1',
            'city' => 'Jakarta', 'province' => 'DKI Jakarta',
            'shipping_destination_id' => 424242,
            'shipping_destination_label' => 'Nowhere at all',
        ])->assertSessionHasErrors('shipping_destination_id');

        $this->assertDatabaseCount('customer_addresses', 0);
    }

    public function test_customer_cannot_update_another_customers_address_destination(): void
    {
        [$store, $customer] = $this->storeAndCustomer();
        $other = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Other', 'email' => 'other@example.com',
            'password' => 'StrongPassword123!',
        ]);
        $address = $other->addresses()->create([
            'store_id' => $store->id, 'label' => 'Home', 'type' => 'home',
            'recipient_name' => 'Other', 'phone' => '0812', 'address' => 'Jl. Lain',
            'city' => 'Bandung', 'province' => 'Jawa Barat',
        ]);

        $this->actingAs($customer, 'customer')
            ->patch('http://shop.localhost/account/addresses/'.$address->id, [
                'label' => 'Hijack', 'type' => 'home', 'recipient_name' => 'X',
                'phone' => '0812', 'address' => 'Jl. X', 'city' => 'X', 'province' => 'Y',
                'shipping_destination_id' => 31711,
                'shipping_destination_label' => 'Gambir',
            ])->assertNotFound();

        $this->assertDatabaseHas('customer_addresses', ['id' => $address->id, 'label' => 'Home', 'shipping_destination_id' => null]);
    }

    public function test_checkout_uses_saved_destination_and_ignores_forged_label(): void
    {
        [$store, $customer, $address] = $this->checkoutSetup(withDestination: true);

        $this->actingAs($customer, 'customer')
            ->withHeader('X-Storefront-Cart-Token', 'stage2-checkout-token')
            ->post('http://shop.localhost/checkout', [
                'shipping_city' => 'Forged City',
                'shipping_province' => 'Forged Province',
                'shipping_destination_id' => 31711,
                'shipping_destination_label' => 'Totally forged label',
                'shipping_courier' => 'jne',
                'shipping_service' => 'REG',
            ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(31711, $order->shipping_destination_id);
        $this->assertSame('Gambir, Jakarta Pusat, DKI Jakarta 10110', $order->shipping_destination_label);
        $this->assertSame('Jakarta Pusat', $order->shipping_city);
    }

    public function test_checkout_with_new_destination_verifies_label_and_saves_it_back(): void
    {
        [$store, $customer, $address] = $this->checkoutSetup(withDestination: false);

        $this->actingAs($customer, 'customer')
            ->withHeader('X-Storefront-Cart-Token', 'stage2-checkout-token')
            ->post('http://shop.localhost/checkout', [
                'shipping_city' => 'Forged City',
                'shipping_province' => 'Forged Province',
                'shipping_destination_id' => 999,
                'shipping_destination_label' => 'Bandung forged label',
                'shipping_courier' => 'jne',
                'shipping_service' => 'REG',
            ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame('Bandung, Jawa Barat 40111', $order->shipping_destination_label);
        $this->assertSame('Bandung', $order->shipping_city);
        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'shipping_destination_id' => 999,
            'shipping_destination_label' => 'Bandung, Jawa Barat 40111',
        ]);
    }

    public function test_volumetric_weight_wins_when_larger_and_dimensions_are_optional(): void
    {
        [$store] = $this->storeAndCustomer();
        $bulky = $store->products()->create([
            'name' => 'Bulky', 'slug' => 'bulky', 'status' => 'active', 'price' => 1000,
            'weight_grams' => 500, 'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 30,
        ]);
        $plain = $store->products()->create([
            'name' => 'Plain', 'slug' => 'plain', 'status' => 'active', 'price' => 1000,
            'weight_grams' => 750,
        ]);
        $partial = $store->products()->create([
            'name' => 'Partial', 'slug' => 'partial', 'status' => 'active', 'price' => 1000,
            'weight_grams' => 800, 'length_cm' => 100,
        ]);

        // 60*40*30/6000 = 12 kg volumetric, far above the 500 g actual weight.
        $this->assertSame(12000, $bulky->chargeableWeightGrams());
        $this->assertSame(750, $plain->chargeableWeightGrams());
        $this->assertSame(800, $partial->chargeableWeightGrams());

        $cart = Cart::query()->create(['store_id' => $store->id, 'session_id' => 'weight-session', 'status' => 'active']);
        foreach ([$bulky, $plain] as $product) {
            $variant = $product->variants()->create(['store_id' => $store->id, 'name' => 'Default', 'sku' => 'SKU-'.$product->id]);
            $cart->items()->create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 1000]);
        }

        $this->assertSame(12750, app(ShippingQuoteService::class)->weight($cart));
    }

    public function test_store_cannot_be_activated_without_shipping_origin(): void
    {
        $store = Team::factory()->create()->stores()->create([
            'name' => 'No Origin', 'slug' => 'no-origin', 'status' => StoreStatus::Draft->value,
        ]);

        try {
            app(StoreLifecycleService::class)->transition($store, StoreStatus::Active);
            $this->fail('Activation without shipping origin should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $this->assertSame(StoreStatus::Draft->value, $store->fresh()->status);

        $settings = $store->settings ?? [];
        data_set($settings, 'shipping.origin_destination_id', 31711);
        data_set($settings, 'shipping.origin_destination_name', 'Gambir, Jakarta Pusat, DKI Jakarta 10110');
        $store->update(['settings' => $settings]);

        app(StoreLifecycleService::class)->transition($store->fresh(), StoreStatus::Active);
        $this->assertSame(StoreStatus::Active->value, $store->fresh()->status);
    }

    public function test_dashboard_warns_about_incomplete_shipping_and_payment_configuration(): void
    {
        config([
            'shipping.providers.rajaongkir.api_key' => null,
            'payments.gateways.midtrans.server_key' => null,
            'payments.gateways.midtrans.client_key' => null,
        ]);
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'Warn Store', 'slug' => 'warn-store', 'currency' => 'IDR']);

        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/dashboard')
                ->has('setupWarnings', 4)
                ->where('setupWarnings.0.key', 'shipping_origin')
                ->where('setupWarnings.1.key', 'shipping_pickup')
                ->where('setupWarnings.2.key', 'shipping_api_key')
                ->where('setupWarnings.3.key', 'payment_keys'),
            );

        $settings = $store->settings ?? [];
        data_set($settings, 'shipping.origin_destination_id', 31711);
        data_set($settings, 'shipping.pickup_name', 'Warn Store');
        data_set($settings, 'shipping.pickup_phone', '081234567890');
        data_set($settings, 'shipping.pickup_address', 'Jl. Merdeka No. 1');
        $store->update(['settings' => $settings]);
        config([
            'shipping.providers.rajaongkir.api_key' => 'configured',
            'payments.gateways.midtrans.server_key' => 'configured',
            'payments.gateways.midtrans.client_key' => 'configured',
            // Stage 5 resolves Midtrans as one group: the signature
            // secret must be present too, or notifications cannot verify.
            'payments.gateways.midtrans.signature_secret_key' => 'configured',
        ]);

        // Stage 5: with the full platform Midtrans group configured the
        // missing-key warnings clear. (This store is still draft, so the
        // active-store platform-fallback warning does not apply yet;
        // that warning is covered by the stage 5 credential tests.)
        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('setupWarnings', 0));
    }

    /** @return array{0: Store, 1: Customer} */
    private function storeAndCustomer(): array
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create([
            'name' => 'Shop', 'slug' => 'shop', 'status' => 'active',
            'settings' => ['shipping' => ['origin_destination_id' => 31711, 'origin_destination_name' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110']],
        ]);
        $store->domains()->create([
            'domain' => 'shop.localhost', 'type' => 'custom', 'status' => 'active',
            'is_primary' => true, 'verified_at' => now(),
        ]);
        $customer = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Customer', 'email' => 'customer@example.com',
            'password' => 'StrongPassword123!', 'phone' => '08123456789',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        return [$store, $customer];
    }

    /** @return array{0: Store, 1: Customer, 2: CustomerAddress} */
    private function checkoutSetup(bool $withDestination): array
    {
        [$store, $customer] = $this->storeAndCustomer();
        $address = $customer->addresses()->create([
            'store_id' => $store->id, 'label' => 'Rumah', 'type' => 'home',
            'recipient_name' => 'Customer', 'phone' => '08123456789',
            'address' => 'Jl. Merdeka No. 1', 'city' => 'Jakarta Pusat',
            'province' => 'DKI Jakarta', 'postal_code' => '10110', 'is_default' => true,
            'shipping_destination_id' => $withDestination ? 31711 : null,
            'shipping_destination_label' => $withDestination ? 'Gambir, Jakarta Pusat, DKI Jakarta 10110' : null,
        ]);
        $product = $store->products()->create([
            'name' => 'Demo Shirt', 'slug' => 'demo-shirt', 'status' => 'active',
            'price' => 100000, 'track_inventory' => true, 'weight_grams' => 500,
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id, 'name' => 'Default', 'sku' => 'DEMO-1', 'price' => 100000,
        ]);
        $variant->inventory()->create(['store_id' => $store->id, 'quantity' => 5, 'reserved_quantity' => 0]);
        $cart = Cart::query()->create([
            'store_id' => $store->id, 'session_id' => 'stage2-checkout-token', 'status' => 'active',
            'customer_id' => $customer->id,
        ]);
        $cart->items()->create([
            'product_id' => $product->id, 'product_variant_id' => $variant->id,
            'quantity' => 1, 'unit_price' => 100000,
        ]);

        return [$store, $customer, $address];
    }
}
