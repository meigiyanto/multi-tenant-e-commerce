<?php

namespace Tests\Feature\Console;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PlatformAdmin;
use App\Models\Store;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MigrateLegacyStorefrontCustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_eligible_mappings_without_changing_source_records(): void
    {
        [$store, $userId, $order, $cart] = $this->legacyRecords();

        $this->artisan('customers:migrate-legacy')->assertExitCode(0);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => null, 'user_id' => $userId]);
        $this->assertDatabaseHas('carts', ['id' => $cart->id, 'customer_id' => null, 'user_id' => $userId]);
        $this->assertDatabaseHas('users', ['id' => $userId, 'email' => 'legacy@example.test']);
    }

    public function test_apply_creates_one_customer_per_store_and_preserves_legacy_user_references(): void
    {
        [$firstStore, $userId, $firstOrder, $firstCart] = $this->legacyRecords();
        $secondStore = $this->store('Second Store');
        $secondOrder = $this->order($secondStore, $userId, 'ORD-LEGACY-SECOND');

        $this->artisan('customers:migrate-legacy', ['--apply' => true])->assertExitCode(0);

        $firstCustomer = Customer::query()->where('store_id', $firstStore->id)->where('email', 'legacy@example.test')->firstOrFail();
        $secondCustomer = Customer::query()->where('store_id', $secondStore->id)->where('email', 'legacy@example.test')->firstOrFail();

        $this->assertNotSame($firstCustomer->id, $secondCustomer->id);
        $this->assertDatabaseHas('orders', ['id' => $firstOrder->id, 'customer_id' => $firstCustomer->id, 'user_id' => $userId]);
        $this->assertDatabaseHas('orders', ['id' => $secondOrder->id, 'customer_id' => $secondCustomer->id, 'user_id' => $userId]);
        $this->assertDatabaseHas('carts', ['id' => $firstCart->id, 'customer_id' => $firstCustomer->id, 'user_id' => $userId]);
        $this->assertDatabaseHas('users', ['id' => $userId, 'email' => 'legacy@example.test']);
        $this->assertDatabaseCount('customers', 2);

        $this->artisan('customers:migrate-legacy', ['--apply' => true])->assertExitCode(0);
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_platform_admin_and_team_members_are_not_automatically_mapped(): void
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create(['name' => 'Protected Store', 'slug' => 'protected-store']);
        $merchantUserId = $this->legacyUser('merchant@example.test');
        $team->members()->attach($merchantUserId, ['role' => 'owner']);
        $platformUserId = $this->legacyUser('platform@example.test');
        PlatformAdmin::query()->create(['user_id' => $platformUserId]);
        $merchantOrder = $this->order($store, $merchantUserId, 'ORD-PROTECTED-MERCHANT');
        $platformOrder = $this->order($store, $platformUserId, 'ORD-PROTECTED-PLATFORM');

        $this->artisan('customers:migrate-legacy', ['--apply' => true])->assertExitCode(1);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseHas('orders', ['id' => $merchantOrder->id, 'customer_id' => null, 'user_id' => $merchantUserId]);
        $this->assertDatabaseHas('orders', ['id' => $platformOrder->id, 'customer_id' => null, 'user_id' => $platformUserId]);
        $this->assertDatabaseHas('users', ['id' => $merchantUserId, 'email' => 'merchant@example.test']);
        $this->assertDatabaseHas('users', ['id' => $platformUserId, 'email' => 'platform@example.test']);
    }

    public function test_orphaned_orders_are_reported_and_block_completion(): void
    {
        $store = $this->store('Orphan Store');
        $order = $this->order($store, null, 'ORD-ORPHAN-ORDER');

        $this->artisan('customers:migrate-legacy', ['--apply' => true])->assertExitCode(1);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => null, 'user_id' => null]);
        $this->assertDatabaseCount('customers', 0);
    }

    /**
     * @return array{Store, int, Order, Cart}
     */
    private function legacyRecords(): array
    {
        $store = $this->store('Legacy Store');
        $userId = $this->legacyUser('legacy@example.test');
        $order = $this->order($store, $userId, 'ORD-LEGACY-PRIMARY');
        $cart = Cart::query()->create([
            'store_id' => $store->id,
            'user_id' => $userId,
            'session_id' => 'legacy-session-token-1234567890',
            'status' => 'active',
        ]);

        return [$store, $userId, $order, $cart];
    }

    private function store(string $name): Store
    {
        $team = Team::factory()->create();

        return $team->stores()->create([
            'name' => $name,
            'slug' => str()->slug($name).'-'.$team->id,
            'status' => 'active',
            'currency' => 'IDR',
        ]);
    }

    private function legacyUser(string $email): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'Legacy Customer',
            'email' => $email,
            'password' => Hash::make('LegacyPassword123!'),
            'email_verified_at' => now(),
            'current_team_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function order(Store $store, ?int $userId, string $number): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'user_id' => $userId,
            'customer_id' => null,
            'order_number' => $number,
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer_name' => 'Legacy Customer',
            'customer_email' => 'legacy@example.test',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jalan Merdeka 1',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '10110',
            'currency' => 'IDR',
            'subtotal' => '100000.00',
            'shipping_amount' => '0.00',
            'discount_amount' => '0.00',
            'total' => '100000.00',
            'placed_at' => now(),
        ]);
    }
}
