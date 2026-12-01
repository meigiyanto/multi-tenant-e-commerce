<?php

namespace Tests\Feature\Stores;

use App\Models\Customer;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOwnershipConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_item_variant_must_belong_to_its_product(): void
    {
        $store = $this->store();
        $first = $this->variant($store, 'first');
        $second = $this->variant($store, 'second');
        $order = $this->order($store);

        $this->expectException(QueryException::class);

        $order->items()->create([
            'store_id' => $store->id,
            'product_id' => $first['product']->id,
            'product_variant_id' => $second['variant']->id,
            'product_name' => $first['product']->name,
            'variant_name' => $second['variant']->name,
            'sku' => $second['variant']->sku,
            'options' => [],
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);
    }

    public function test_inventory_reservation_variant_must_match_its_inventory(): void
    {
        $store = $this->store();
        $first = $this->variant($store, 'first');
        $second = $this->variant($store, 'second');
        $inventory = $first['variant']->inventory()->create([
            'store_id' => $store->id,
            'quantity' => 10,
        ]);
        $order = $this->order($store);

        $this->expectException(QueryException::class);

        InventoryReservation::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'inventory_id' => $inventory->id,
            'product_variant_id' => $second['variant']->id,
            'quantity' => 1,
            'status' => 'reserved',
        ]);
    }

    public function test_refund_payment_transaction_must_belong_to_the_same_order_and_customer(): void
    {
        $store = $this->store();
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Refund Customer',
            'email' => 'refund-customer@example.com',
            'password' => 'password',
        ]);
        $firstOrder = $this->order($store, $customer);
        $secondOrder = $this->order($store, $customer);
        $otherTransaction = $secondOrder->paymentTransactions()->create([
            'store_id' => $store->id,
            'gateway' => 'midtrans',
            'gateway_order_id' => 'REFUND-OTHER-ORDER',
            'amount' => 10000,
            'currency' => 'IDR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        $firstOrder->refundRequests()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'payment_transaction_id' => $otherTransaction->id,
            'status' => 'requested',
            'reason' => 'A valid reason for requesting this refund.',
        ]);
    }

    private function store(): \App\Models\Store
    {
        $team = Team::factory()->create();

        return $team->stores()->create([
            'name' => 'Ownership Test Store',
            'slug' => 'ownership-test-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);
    }

    /** @return array{product: \App\Models\Product, variant: \App\Models\ProductVariant} */
    private function variant(\App\Models\Store $store, string $suffix): array
    {
        $product = $store->products()->create([
            'name' => 'Product '.$suffix,
            'slug' => 'product-'.$suffix,
            'status' => 'active',
            'price' => 10000,
            'track_inventory' => true,
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Variant '.$suffix,
            'sku' => 'SKU-'.$suffix.'-'.$store->id,
            'is_active' => true,
        ]);

        return ['product' => $product, 'variant' => $variant];
    }

    private function order(\App\Models\Store $store, ?Customer $customer = null): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer?->id,
            'order_number' => 'ORD-OWNERSHIP-'.str()->upper(str()->random(10)),
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer_name' => 'Test Customer',
            'customer_email' => $customer?->email ?? 'guest@example.com',
            'customer_phone' => '+628123456789',
            'shipping_address' => 'Test Street 1',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => $store->currency,
            'subtotal' => 10000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 10000,
            'placed_at' => now(),
        ]);
    }
}
