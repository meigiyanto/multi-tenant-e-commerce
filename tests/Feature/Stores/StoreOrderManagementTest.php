<?php

namespace Tests\Feature\Stores;

use App\Enums\TeamRole;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_owner_can_filter_orders_without_leaking_other_store_orders(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $this->createOrder($store, 'ORD-PAID', 'processing', 'paid');
        $this->createOrder($store, 'ORD-PENDING', 'pending', 'pending');
        [, , $otherStore] = $this->ownedStore();
        $this->createOrder($otherStore, 'ORD-OTHER', 'processing', 'paid');

        $this->actingAs($user)
            ->get(route('teams.stores.orders.index', [
                'team' => $team,
                'store' => $store,
                'status' => 'processing',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/orders/index')
                ->where('filters.status', 'processing')
                ->where('orders.total', 1)
                ->where('orders.data.0.order_number', 'ORD-PAID'),
            );
    }

    public function test_team_member_without_store_management_permission_cannot_view_orders(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Member->value]);
        $store = $team->stores()->create(['name' => 'Member Store', 'slug' => 'member-store']);

        $this->actingAs($user)
            ->get(route('teams.stores.orders.index', ['team' => $team, 'store' => $store]))
            ->assertForbidden();
    }

    public function test_order_detail_rejects_order_from_another_store(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        [, , $otherStore] = $this->ownedStore();
        $order = $this->createOrder($otherStore, 'ORD-OTHER', 'processing', 'paid');

        $this->actingAs($user)
            ->get(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertNotFound();
    }

    public function test_paid_processing_order_can_be_marked_shipped_and_history_is_recorded(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SHIP', 'processing', 'paid');

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
                'courier' => 'jne',
                'service' => 'REG',
                'tracking_number' => 'JNE123456789',
                'note' => 'Handed to courier.',
            ])
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team->slug, 'store' => $store->id, 'order' => $order->id]));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'store_id' => $store->id,
            'status' => 'shipped',
            'payment_status' => 'paid',
            'shipping_tracking_number' => 'JNE123456789',
            'shipping_tracking_url' => 'https://www.jne.co.id/id/tracking/trace',
        ]);
        $this->assertDatabaseHas('shipments', [
            'store_id' => $store->id,
            'order_id' => $order->id,
            'courier' => 'jne',
            'service' => 'REG',
            'tracking_number' => 'JNE123456789',
            'tracking_url' => 'https://www.jne.co.id/id/tracking/trace',
            'status' => 'shipped',
        ]);
        $this->assertNotNull(Shipment::query()->where('order_id', $order->id)->value('shipped_at'));
        $this->assertDatabaseHas('order_status_histories', [
            'store_id' => $store->id,
            'order_id' => $order->id,
            'user_id' => $user->id,
            'from_status' => 'processing',
            'to_status' => 'shipped',
            'note' => 'Handed to courier.',
        ]);
    }

    public function test_merchant_from_another_store_cannot_ship_this_stores_order(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-VICTIM', 'processing', 'paid');
        [$otherUser, $otherTeam, $otherStore] = $this->ownedStore();

        $this->actingAs($otherUser)
            ->patch(route('teams.stores.orders.status', ['team' => $otherTeam, 'store' => $otherStore, 'order' => $order]), [
                'status' => 'shipped',
                'courier' => 'jne',
                'tracking_number' => 'JNE123456789',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_invalid_tracking_number_for_the_courier_is_rejected(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-BAD-RESI', 'processing', 'paid');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
                'courier' => 'jne',
                'tracking_number' => 'ABC!',
            ])
            ->assertSessionHasErrors('tracking_number');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_delivered_transition_updates_the_shipment(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-DELIVER', 'processing', 'paid');

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
                'courier' => 'sicepat',
                'service' => 'BEST',
                'tracking_number' => '001234567890',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'courier' => 'sicepat',
            'tracking_url' => 'https://www.sicepat.com/checkAwb',
            'status' => 'shipped',
        ]);

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'delivered',
                'note' => 'Received by customer.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'delivered']);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'status' => 'delivered',
            'notes' => 'Received by customer.',
        ]);
        $this->assertNotNull(Shipment::query()->where('order_id', $order->id)->value('delivered_at'));
    }

    public function test_customer_tracking_page_shows_shipment_details(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SHIP-TRACK', 'processing', 'paid');

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
                'courier' => 'jnt',
                'service' => 'EZ',
                'tracking_number' => 'JP1234567890',
            ])
            ->assertRedirect();

        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->get(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order-tracking')
                ->where('order.tracking_number', 'JP1234567890')
                ->where('order.tracking_url', 'https://www.jet.co.id/track')
                ->where('order.shipment.courier', 'jnt')
                ->where('order.shipment.courier_label', 'J&T Express')
                ->where('order.shipment.service', 'EZ')
                ->where('order.shipment.tracking_number', 'JP1234567890')
                ->where('order.shipment.tracking_url', 'https://www.jet.co.id/track')
                ->where('order.shipment.status', 'shipped'),
            );
    }

    public function test_customer_can_view_order_tracking_with_a_valid_token(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-TRACK', 'shipped', 'paid');
        $order->update([
            'shipping_tracking_number' => 'JNE123456789',
            'shipping_tracking_url' => 'https://tracking.example.test/JNE123456789',
            'shipped_at' => now(),
        ]);
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->get(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order-tracking')
                ->where('order.order_number', 'ORD-TRACK')
                ->where('order.status', 'shipped')
                ->where('order.tracking_number', 'JNE123456789'),
            );
    }

    public function test_customer_cannot_view_order_tracking_with_an_invalid_token(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-PRIVATE', 'processing', 'paid');

        $this->get(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => 'invalid-token',
        ]))->assertNotFound();
    }

    public function test_unpaid_order_cannot_enter_fulfillment(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-UNPAID', 'processing', 'pending');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
            ])
            ->assertSessionHasErrors('tracking_number');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing', 'payment_status' => 'pending']);
        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_order_cannot_skip_from_processing_to_delivered(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SKIP', 'processing', 'paid');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'delivered',
            ])
            ->assertSessionHasErrors('note');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseCount('order_status_histories', 0);
    }

    private function ownedStore(): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create([
            'name' => 'Order Store',
            'slug' => 'order-store-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        return [$user, $team, $store];
    }

    private function createOrder(Store $store, string $number, string $status, string $paymentStatus): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'order_number' => $number,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'customer_name' => 'Order Customer',
            'customer_email' => 'customer@example.test',
            'customer_phone' => '08123456789',
            'shipping_address' => 'Jalan Merdeka 1',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '10110',
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
            'currency' => $store->currency,
            'subtotal' => '100000.00',
            'shipping_amount' => '10000.00',
            'discount_amount' => '0.00',
            'total' => '110000.00',
            'placed_at' => now(),
        ]);
    }
}
