<?php

namespace Tests\Feature\Stores;

use App\Enums\TeamRole;
use App\Models\Order;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\Shipping\ShipmentBookingService;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_store_owner_can_view_order_lifecycle_timeline(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-TIMELINE', 'processing', 'paid');

        $this->actingAs($user)
            ->get(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/orders/show')
                ->has('order.timeline.milestones', 8)
                ->where('order.timeline.milestones.0.title', 'Pesanan dibuat')
                ->where('order.timeline.milestones.1.title', 'Pesanan diterima toko')
                ->where('order.timeline.milestones.2.state', 'complete')
                ->where('order.timeline.refund', null),
            );
    }

    public function test_paid_processing_order_can_be_marked_shipped_and_history_is_recorded(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SHIP', 'processing', 'paid');
        $order->update(['shipping_etd' => '2-3', 'preparation_status' => 'ready', 'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true], 'preparation_ready_at' => now()]);

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.handover', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'shipping_handover_method' => 'pickup',
                'tracking_number' => 'JNE123456789',
                'shipping_handover_notes' => 'Handed to courier.',
            ])
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team->slug, 'store' => $store->id, 'order' => $order->id]));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'store_id' => $store->id, 'status' => 'shipped', 'payment_status' => 'paid']);
        $shippedOrder = $order->fresh();
        $this->assertSame(2, (int) $shippedOrder->shipped_at->diffInDays($shippedOrder->estimated_delivery_start_at));
        $this->assertSame(3, (int) $shippedOrder->shipped_at->diffInDays($shippedOrder->estimated_delivery_end_at));
        $this->assertDatabaseHas('order_status_histories', [
            'store_id' => $store->id,
            'order_id' => $order->id,
            'user_id' => $user->id,
            'from_status' => 'processing',
            'to_status' => 'shipped',
            'note' => 'Package handover confirmed by the store. Handed to courier.',
        ]);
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
                ->where('order.tracking_number', 'JNE123456789')
                ->where('order.is_simulated_shipment', false)
                ->has('order.timeline.milestones', 8)
                ->where('order.timeline.milestones.0.title', 'Pesanan dibuat')
                ->where('order.timeline.milestones.2.state', 'complete'),
            );
    }


    public function test_customer_tracking_page_displays_eta_and_live_courier_events(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-LIVE-TRACK', 'shipped', 'paid');
        $order->update([
            'shipping_courier' => 'jne',
            'shipping_etd' => '2-3',
            'shipping_tracking_number' => 'JNE123456789',
            'shipped_at' => now()->subDay(),
            'estimated_delivery_start_at' => now()->addDay(),
            'estimated_delivery_end_at' => now()->addDays(2),
        ]);
        $this->app['env'] = 'production';
        config([
            'shipping.tracking_enabled' => true,
            'shipping.providers.rajaongkir.api_key' => 'demo-api-key',
        ]);
        Http::fake([
            'rajaongkir.komerce.id/api/v1/track/waybill*' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [
                    'summary' => ['status' => 'In Transit'],
                    'manifest' => [[
                        'manifest_description' => 'Shipment received',
                        'manifest_date' => '2026-12-08',
                        'manifest_time' => '10:30:00',
                        'city_name' => 'Jakarta',
                    ]],
                ],
            ]),
        ]);
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->get(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order-tracking')
                ->where('order.tracking_status', 'In Transit')
                ->where('order.tracking_events.0.description', 'Shipment received')
                ->where('order.tracking_events.0.city', 'Jakarta')
                ->where('order.timeline.courier_events.0.description', 'Shipment received')
                ->where('order.estimated_delivery_start_at', $order->fresh()->estimated_delivery_start_at->toISOString()),
            );
    }

    public function test_development_does_not_request_live_courier_tracking_even_when_enabled(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-DEV-TRACK', 'shipped', 'paid');
        $order->update([
            'shipping_courier' => 'jne',
            'shipping_tracking_number' => 'JNE123456789',
            'shipped_at' => now(),
        ]);

        $this->app['env'] = 'local';
        config([
            'shipping.tracking_enabled' => true,
            'shipping.providers.rajaongkir.api_key' => 'demo-api-key',
        ]);
        Http::fake();
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->get(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order-tracking')
                ->where('order.order_number', 'ORD-DEV-TRACK')
                ->where('order.tracking_status', null)
                ->where('order.tracking_events', []),
            );

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/track/waybill'));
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

    public function test_customer_can_open_order_tracking_lookup_page(): void
    {
        $this->get(route('storefront.orders.track.lookup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order-tracking-lookup'),
            );
    }

    public function test_customer_can_find_order_using_order_number_and_email(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-LOOKUP-EMAIL', 'shipped', 'paid');
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->post(route('storefront.orders.track.lookup.submit'), [
            'order_number' => $order->order_number,
            'contact' => 'CUSTOMER@example.test',
        ])->assertRedirect(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]));
    }

    public function test_customer_can_find_order_using_order_number_and_phone_with_country_code(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-LOOKUP-PHONE', 'processing', 'paid');
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));

        $this->post(route('storefront.orders.track.lookup.submit'), [
            'order_number' => $order->order_number,
            'contact' => '+62 812-3456-789',
        ])->assertRedirect(route('storefront.orders.track', [
            'orderNumber' => $order->order_number,
            'token' => $token,
        ]));
    }

    public function test_order_tracking_lookup_does_not_disclose_orders_when_contact_does_not_match(): void
    {
        [, , $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-LOOKUP-PRIVATE', 'shipped', 'paid');

        $this->from(route('storefront.orders.track.lookup'))
            ->post(route('storefront.orders.track.lookup.submit'), [
                'order_number' => $order->order_number,
                'contact' => 'someone-else@example.test',
            ])
            ->assertRedirect(route('storefront.orders.track.lookup'))
            ->assertSessionHasErrors('lookup');
    }

    public function test_store_owner_can_create_a_simulated_shipment_without_calling_a_courier(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SIM-SHIP', 'processing', 'paid');
        $order->update(['shipping_courier' => 'jne', 'shipping_service' => 'REG', 'preparation_status' => 'ready', 'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true]]);

        Http::fake();

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.simulate', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team->slug, 'store' => $store->id, 'order' => $order->id]));

        $bookedOrder = $order->fresh();
        $this->assertSame('booked', $bookedOrder->shipping_booking_status);
        $this->assertSame('simulation', $bookedOrder->shipping_mode);
        $this->assertStringStartsWith('SIM-JNE-', (string) $bookedOrder->shipping_tracking_number);
        $this->assertSame($bookedOrder->shipping_tracking_number, $bookedOrder->shipping_booking_reference);
        $this->assertNotNull($bookedOrder->shipping_booked_at);
        $this->assertSame('processing', $bookedOrder->status);
        Http::assertNothingSent();
    }

    public function test_production_cannot_create_a_simulated_shipment(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-LIVE-SHIP-BLOCKED', 'processing', 'paid');
        $order->update(['shipping_courier' => 'jne', 'shipping_service' => 'REG']);
        $this->app['env'] = 'production';

        try {
            app(ShipmentBookingService::class)->createSimulation($store, $order);
            $this->fail('Production must reject simulated shipment booking.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shipment', $exception->errors());
        }

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'shipping_booking_status' => 'not_booked',
            'shipping_tracking_number' => null,
        ]);
    }

    public function test_store_owner_can_confirm_real_courier_handover_and_mark_order_shipped(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-HANDOVER-PICKUP', 'processing', 'paid');
        $order->update([
            'preparation_status' => 'ready',
            'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true],
        ]);

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.handover', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'shipping_handover_method' => 'pickup',
                'tracking_number' => 'JNE123456789',
                'shipping_handover_recipient' => 'Courier Officer',
                'shipping_handover_reference' => 'PICKUP-001',
                'shipping_handover_notes' => 'Package checked at pickup.',
            ])
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team->slug, 'store' => $store->id, 'order' => $order->id]));

        $shipped = $order->fresh();
        $this->assertSame('shipped', $shipped->status);
        $this->assertSame('JNE123456789', $shipped->shipping_tracking_number);
        $this->assertSame('pickup', $shipped->shipping_handover_method);
        $this->assertSame('Courier Officer', $shipped->shipping_handover_recipient);
        $this->assertNotNull($shipped->shipping_handed_over_at);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'to_status' => 'shipped']);
    }

    public function test_simulated_shipment_can_only_use_simulated_handover_in_development(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-HANDOVER-SIM', 'processing', 'paid');
        $order->update([
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
            'preparation_status' => 'ready',
            'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true],
        ]);
        app(ShipmentBookingService::class)->createSimulation($store, $order);

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.handover', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'shipping_handover_method' => 'pickup',
                'tracking_number' => $order->fresh()->shipping_tracking_number,
            ])
            ->assertSessionHasErrors('shipping_handover_method');

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.handover', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'shipping_handover_method' => 'simulation',
                'tracking_number' => $order->fresh()->shipping_tracking_number,
            ])
            ->assertRedirect();

        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame('simulation', $order->fresh()->shipping_handover_method);
    }

    public function test_handover_cannot_be_confirmed_before_preparation_is_ready(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-HANDOVER-NOT-READY', 'processing', 'paid');

        $this->actingAs($user)
            ->post(route('teams.stores.orders.shipment.handover', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'shipping_handover_method' => 'pickup',
                'tracking_number' => 'JNE123456789',
            ])
            ->assertSessionHasErrors('shipping_handover_method');

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertNull($order->fresh()->shipping_handed_over_at);
    }

    public function test_simulated_shipment_can_progress_through_carrier_events_and_customer_confirmation(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SIM-FULL-TRACK', 'processing', 'paid');
        $order->update([
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
            'preparation_status' => 'ready',
            'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true],
        ]);

        app(ShipmentBookingService::class)->createSimulation($store, $order);
        $this->actingAs($user)->post(route('teams.stores.orders.shipment.handover', [
            'team' => $team, 'store' => $store, 'order' => $order,
        ]), [
            'shipping_handover_method' => 'simulation',
            'tracking_number' => $order->fresh()->shipping_tracking_number,
        ])->assertRedirect();

        for ($step = 0; $step < 4; $step++) {
            $this->actingAs($user)->post(route('teams.stores.orders.shipment.simulation.advance', [
                'team' => $team, 'store' => $store, 'order' => $order,
            ]))->assertRedirect();
        }

        $this->assertDatabaseCount('shipment_tracking_events', 4);
        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));
        $this->get(route('storefront.orders.track', ['orderNumber' => $order->order_number, 'token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.customer_can_confirm_delivery', true)
                ->where('order.is_simulated_shipment', true)
                ->where('order.shipping_mode', 'simulation')
                ->where('order.timeline.milestones.6.state', 'complete')
                ->has('order.timeline.courier_events', 4),
            );

        $this->post(route('storefront.orders.track.confirm-delivery', ['orderNumber' => $order->order_number]), [
            'token' => $token,
        ])->assertRedirect(route('storefront.orders.track', ['orderNumber' => $order->order_number, 'token' => $token]));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'delivered']);
        $this->assertDatabaseCount('shipment_tracking_events', 5);
    }

    public function test_simulated_delivery_cannot_be_confirmed_before_out_for_delivery(): void
    {
        [$user, $team, $store] = $this->ownedStore();
        $order = $this->createOrder($store, 'ORD-SIM-EARLY-CONFIRM', 'processing', 'paid');
        $order->update([
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
            'preparation_status' => 'ready',
            'preparation_checklist' => ['items_verified' => true, 'stock_verified' => true, 'items_picked' => true, 'quality_checked' => true, 'packed' => true, 'label_prepared' => true, 'handover_ready' => true],
        ]);
        app(ShipmentBookingService::class)->createSimulation($store, $order);
        $this->actingAs($user)->post(route('teams.stores.orders.shipment.handover', [
            'team' => $team, 'store' => $store, 'order' => $order,
        ]), [
            'shipping_handover_method' => 'simulation',
            'tracking_number' => $order->fresh()->shipping_tracking_number,
        ])->assertRedirect();

        $token = hash_hmac('sha256', 'order-tracking|'.$order->order_number, (string) config('app.key'));
        $this->from('/track/'.$order->order_number.'?token='.$token)
            ->post(route('storefront.orders.track.confirm-delivery', ['orderNumber' => $order->order_number]), ['token' => $token])
            ->assertSessionHasErrors('delivery');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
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
            'currency' => $store->currency,
            'subtotal' => '100000.00',
            'shipping_amount' => '10000.00',
            'discount_amount' => '0.00',
            'total' => '110000.00',
            'placed_at' => now(),
        ]);
    }
}
