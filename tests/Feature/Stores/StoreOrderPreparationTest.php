<?php

namespace Tests\Feature\Stores;

use App\Enums\TeamRole;
use App\Models\Order;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreOrderPreparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_owner_can_save_preparation_progress_and_package_details(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-PREP-PROGRESS');

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.preparation', compact('team', 'store', 'order')), [
                'preparation_status' => 'in_progress',
                'preparation_checklist' => [
                    'items_verified' => true,
                    'stock_verified' => true,
                    'items_picked' => true,
                ],
                'package_weight_grams' => 1250,
                'package_length_cm' => 30,
                'package_width_cm' => 20,
                'package_height_cm' => 15,
                'package_count' => 2,
                'preparation_notes' => 'Fragile items packed separately.',
            ])
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team->slug, 'store' => $store->id, 'order' => $order->id]));

        $saved = $order->fresh();
        $this->assertSame('in_progress', $saved->preparation_status);
        $this->assertSame(1250, $saved->package_weight_grams);
        $this->assertSame(2, $saved->package_count);
        $this->assertSame('Fragile items packed separately.', $saved->preparation_notes);
        $this->assertTrue($saved->preparation_checklist['items_verified']);
        $this->assertFalse($saved->preparation_checklist['packed']);
        $this->assertNotNull($saved->preparation_started_at);
        $this->assertNull($saved->preparation_ready_at);
    }

    public function test_order_cannot_be_marked_ready_until_every_checklist_item_is_complete(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-PREP-INCOMPLETE');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.preparation', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'preparation_status' => 'ready',
                'preparation_checklist' => [
                    'items_verified' => true,
                    'stock_verified' => true,
                    'items_picked' => true,
                    'quality_checked' => true,
                    'packed' => true,
                    'label_prepared' => true,
                ],
                'package_count' => 1,
            ])
            ->assertSessionHasErrors('preparation_checklist');

        $this->assertSame('not_started', $order->fresh()->preparation_status);
        $this->assertNull($order->fresh()->preparation_ready_at);
    }

    public function test_store_owner_can_mark_order_ready_and_unlock_shipping_actions(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-PREP-READY');
        $checklist = [
            'items_verified' => true,
            'stock_verified' => true,
            'items_picked' => true,
            'quality_checked' => true,
            'packed' => true,
            'label_prepared' => true,
            'handover_ready' => true,
        ];

        $this->actingAs($user)
            ->patch(route('teams.stores.orders.preparation', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'preparation_status' => 'ready',
                'preparation_checklist' => $checklist,
                'package_count' => 1,
                'package_weight_grams' => 900,
            ])
            ->assertRedirect();

        $this->assertSame('ready', $order->fresh()->preparation_status);
        $this->assertNotNull($order->fresh()->preparation_ready_at);

        $this->actingAs($user)
            ->get(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.preparation.status', 'ready')
                ->where('order.next_status', 'shipped')
                ->where('order.timeline.milestones.3.state', 'complete'),
            );
    }

    public function test_order_cannot_be_marked_shipped_before_preparation_is_ready(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SHIP-BEFORE-PREP');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.status', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'status' => 'shipped',
                'tracking_number' => 'JNE123456789',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('processing', $order->fresh()->status);
    }

    public function test_unpaid_order_cannot_be_prepared(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-PREP-UNPAID', 'pending');

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->patch(route('teams.stores.orders.preparation', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'preparation_status' => 'in_progress',
                'preparation_checklist' => ['items_verified' => false],
                'package_count' => 1,
            ])
            ->assertSessionHasErrors('preparation_status');

        $this->assertSame('not_started', $order->fresh()->preparation_status);
    }

    private function ownedStore(): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create([
            'name' => 'Preparation Store',
            'slug' => 'preparation-store-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        return [$user, $team, $store];
    }

    private function createOrder(Store $store, string $number, string $paymentStatus = 'paid'): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'order_number' => $number,
            'status' => 'processing',
            'payment_status' => $paymentStatus,
            'customer_name' => 'Preparation Customer',
            'customer_email' => 'customer@example.test',
            'customer_phone' => '08123456789',
            'shipping_address' => 'Jalan Merdeka 1',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '10110',
            'currency' => $store->currency,
            'subtotal' => '100000.00',
            'shipping_amount' => '10000.00',
            'discount_amount' => '0.00',
            'total' => '110000.00',
            'placed_at' => now(),
        ]);
    }
}
