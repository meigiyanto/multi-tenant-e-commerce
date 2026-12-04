<?php

namespace Tests\Feature\Storefront;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EngagementTenantIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_wishlist_rejects_a_customer_from_another_store(): void
    {
        $store = $this->makeStore('wishlist-local');
        $otherStore = $this->makeStore('wishlist-foreign');
        $customer = $this->makeCustomer($otherStore, 'foreign-customer@example.com');
        $product = $this->makeProduct($store);

        $this->expectException(QueryException::class);

        DB::table('customer_wishlists')->insert([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_wishlist_rejects_a_product_from_another_store(): void
    {
        $store = $this->makeStore('wishlist-owner');
        $otherStore = $this->makeStore('wishlist-product');
        $customer = $this->makeCustomer($store, 'local-customer@example.com');
        $product = $this->makeProduct($otherStore);

        $this->expectException(QueryException::class);

        DB::table('customer_wishlists')->insert([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_review_must_reference_an_order_owned_by_the_same_customer_and_store(): void
    {
        $store = $this->makeStore('review-owner');
        $customer = $this->makeCustomer($store, 'reviewer@example.com');
        $otherCustomer = $this->makeCustomer($store, 'order-owner@example.com');
        $product = $this->makeProduct($store);
        $order = $this->makeOrder($store, $otherCustomer);

        $this->expectException(QueryException::class);

        DB::table('product_reviews')->insert([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'rating' => 5,
            'title' => 'Verified review',
            'body' => 'This review must be tied to the reviewer\'s own order.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeStore(string $slug): Store
    {
        $team = Team::factory()->create();

        return $team->stores()->create([
            'name' => $slug,
            'slug' => $slug,
            'status' => 'active',
        ]);
    }

    private function makeCustomer(Store $store, string $email): Customer
    {
        return Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Test Customer',
            'email' => $email,
            'password' => Hash::make('StrongPassword123!'),
            'email_verified_at' => now(),
        ]);
    }

    private function makeProduct(Store $store): Product
    {
        return $store->products()->create([
            'name' => 'Test Product '.$store->id,
            'slug' => 'test-product-'.$store->id,
            'status' => 'active',
            'price' => 10000,
            'track_inventory' => false,
        ]);
    }

    private function makeOrder(Store $store, Customer $customer): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-TEST-'.$customer->id,
            'status' => 'completed',
            'payment_status' => 'paid',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08123456789',
            'shipping_address' => 'Test address',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => 'IDR',
            'subtotal' => 10000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 10000,
            'placed_at' => now(),
        ]);
    }
}
