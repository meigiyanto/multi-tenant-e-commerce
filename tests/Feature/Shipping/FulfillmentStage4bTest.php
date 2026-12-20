<?php

namespace Tests\Feature\Shipping;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Stage 4b: Komerce driver + merchant actions, exercised only through
 * Http::fake with response shapes taken from the official documentation
 * (meta/data envelope; Store Order returns order_no, Pickup returns the
 * AWB, Label returns path + base_64, History AWB returns history[]).
 * No real API call and no real key is involved.
 */
class FulfillmentStage4bTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.fulfillment.providers.komerce.api_key' => 'test-sandbox-key',
            'shipping.fulfillment.providers.komerce.base_url' => 'https://api-sandbox.collaborator.komerce.id',
        ]);
        Storage::fake('local');
    }

    public function test_booking_and_pickup_issue_awb_and_mirror_it_on_the_order(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce();

        $this->actingAs($user)
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertRedirect(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertSessionHas('success');

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('komerce', $shipment->provider);
        $this->assertSame('KOMTESTORDER0001', $shipment->provider_order_no);
        $this->assertSame('KOMERKOMTESTAWB001', $shipment->tracking_number);
        $this->assertSame(Shipment::STATUS_PICKUP_SCHEDULED, $shipment->status);
        $this->assertNotNull($shipment->booked_at);
        $this->assertNotNull($shipment->pickup_scheduled_at);
        $this->assertSame(['booked', 'pickup_scheduled'], $shipment->events->pluck('status')->all());

        // The parcel is not handed over yet: order stays processing, but
        // the AWB is mirrored for the customer tracking page.
        $order->refresh();
        $this->assertSame('processing', $order->status);
        $this->assertSame('KOMERKOMTESTAWB001', $order->shipping_tracking_number);

        // Store Order payload follows the documented fields, with the
        // route-dependent service type resolved from calculate (REG ->
        // REG23) and non-COD bank-transfer values.
        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/order/api/v1/orders/store')) {
                return false;
            }
            $data = $request->data();

            return $request->hasHeader('x-api-key', 'test-sandbox-key')
                && $data['shipping'] === 'JNE'
                && $data['shipping_type'] === 'REG23'
                && $data['payment_method'] === 'BANK TRANSFER'
                && $data['shipping_cost'] === 18000
                && $data['shipping_cashback'] === 4500
                && $data['service_fee'] === 0
                && $data['cod_value'] === 0
                && $data['grand_total'] === 329000 + 18000
                && $data['shipper_destination_id'] === 31711
                && $data['receiver_destination_id'] === 40121
                && $data['shipper_phone'] === '6281234567890'
                && $data['receiver_phone'] === '081234567890'
                && $data['order_details'][0]['product_name'] === 'Linen Relaxed Blouse';
        });
    }

    public function test_booking_is_idempotent_and_never_books_twice(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce();

        $payload = [
            'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
            'vehicle' => 'Motor',
        ];

        $this->actingAs($user)->post($this->pickupUrl($team, $store, $order), $payload)->assertSessionHas('success');
        $this->actingAs($user)->post($this->pickupUrl($team, $store, $order), $payload)->assertSessionHas('success');

        $this->assertSame(1, Shipment::query()->where('order_id', $order->id)->count());
        $storeCalls = collect(Http::recorded())->filter(
            fn (array $pair): bool => str_contains($pair[0]->url(), '/order/api/v1/orders/store')
        );
        $pickupCalls = collect(Http::recorded())->filter(
            fn (array $pair): bool => str_contains($pair[0]->url(), '/order/api/v1/pickup/request')
        );
        $this->assertCount(1, $storeCalls);
        $this->assertCount(1, $pickupCalls);
    }

    public function test_insufficient_balance_fails_friendly_and_leaves_no_shipment(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce([
            '*/order/api/v1/orders/store' => Http::response([
                'meta' => ['message' => 'Saldo tidak mencukupi', 'code' => 400, 'status' => 'failed'],
                'data' => null,
            ], 400),
        ]);

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame(0, Shipment::query()->where('order_id', $order->id)->count());
        $this->assertSame('processing', $order->fresh()->status);
    }

    public function test_unmatched_checkout_service_fails_friendly(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce([
            '*/tariff/api/v1/calculate*' => Http::response([
                'meta' => ['message' => 'Success Calculate Shipping', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'calculate_reguler' => [[
                        'shipping_name' => 'SICEPAT', 'service_name' => 'REG', 'weight' => 1,
                        'is_cod' => true, 'shipping_cost' => 20000, 'shipping_cashback' => 0,
                        'shipping_cost_net' => 20000, 'grandtotal' => 349000, 'service_fee' => 0,
                        'net_income' => 329000, 'etd' => '2-3 day',
                    ]],
                    'calculate_cargo' => [],
                    'calculate_instant' => [],
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame(0, Shipment::query()->where('order_id', $order->id)->count());
    }

    public function test_pickup_window_and_vehicle_rules_are_validated_before_calling_provider(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        Http::fake();

        // Less than 90 minutes ahead.
        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addMinutes(30)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHasErrors('fulfillment');

        // Motorcycle over the 5 kg limit.
        $order->update(['shipping_weight_grams' => 6000]);
        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHasErrors('fulfillment');

        Http::assertNothingSent();
    }

    public function test_label_is_generated_stored_and_downloadable_by_owning_store_only(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce();
        $this->bookPickup($user, $team, $store, $order);

        $this->actingAs($user)
            ->post(route('teams.stores.orders.fulfillment.label', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertSessionHas('success');

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertNotNull($shipment->label_url);
        Storage::disk('local')->assertExists($shipment->label_url);

        $this->actingAs($user)
            ->get(route('teams.stores.orders.fulfillment.label.download', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Another tenant cannot download this store's label.
        [$otherUser, $otherTeam, $otherStore] = $this->ownerTeamStore('other');
        $this->actingAs($otherUser)
            ->get(route('teams.stores.orders.fulfillment.label.download', ['team' => $otherTeam, 'store' => $otherStore, 'order' => $order]))
            ->assertNotFound();
    }

    public function test_cancel_returns_order_to_processing_and_clears_awb_mirror(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce();
        $this->bookPickup($user, $team, $store, $order);

        $this->actingAs($user)
            ->post(route('teams.stores.orders.fulfillment.cancel', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->assertSessionHas('success');

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame(Shipment::STATUS_CANCELLED, $shipment->status);
        $this->assertNotNull($shipment->cancelled_at);

        $order->refresh();
        $this->assertSame('processing', $order->status);
        $this->assertNull($order->shipping_tracking_number);
    }

    public function test_tracking_sync_fills_events_without_duplicates(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder();
        $this->fakeKomerce();
        $this->bookPickup($user, $team, $store, $order);

        $url = route('teams.stores.orders.fulfillment.tracking.sync', ['team' => $team, 'store' => $store, 'order' => $order]);
        $this->actingAs($user)->post($url)->assertSessionHas('success');
        $this->actingAs($user)->post($url)->assertSessionHas('success');

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $trackingEvents = $shipment->events->whereIn('status', ['picked_up', 'in_transit']);
        $this->assertCount(2, $trackingEvents);
        $this->assertSame('in_transit', $shipment->provider_status);
    }

    public function test_other_tenant_cannot_book_or_cancel_this_stores_order(): void
    {
        [, $team, $store, $order] = $this->paidOrder();
        [$otherUser, $otherTeam, $otherStore] = $this->ownerTeamStore('other');
        Http::fake();

        $this->actingAs($otherUser)
            ->post($this->pickupUrl($otherTeam, $otherStore, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->post(route('teams.stores.orders.fulfillment.cancel', ['team' => $otherTeam, 'store' => $otherStore, 'order' => $order]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_pos_order_is_rejected_friendly_without_calling_provider(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder(courier: 'pos', service: 'REG');
        Http::fake();

        $this->actingAs($user)
            ->from(route('teams.stores.orders.show', ['team' => $team, 'store' => $store, 'order' => $order]))
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHasErrors('fulfillment');

        Http::assertNothingSent();
        $this->assertSame(0, Shipment::query()->where('order_id', $order->id)->count());
    }

    /** @param array<string, mixed> $overrides */
    private function fakeKomerce(array $overrides = []): void
    {
        Http::fake(array_merge([
            '*/tariff/api/v1/calculate*' => Http::response([
                'meta' => ['message' => 'Success Calculate Shipping', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'calculate_reguler' => [
                        [
                            'shipping_name' => 'JNE', 'service_name' => 'REG23', 'weight' => 1,
                            'is_cod' => true, 'shipping_cost' => 18000, 'shipping_cashback' => 4500,
                            'shipping_cost_net' => 13500, 'grandtotal' => 347000, 'service_fee' => 0,
                            'net_income' => 329000, 'etd' => '2 day',
                        ],
                        [
                            'shipping_name' => 'SICEPAT', 'service_name' => 'REG', 'weight' => 1,
                            'is_cod' => true, 'shipping_cost' => 20000, 'shipping_cashback' => 0,
                            'shipping_cost_net' => 20000, 'grandtotal' => 349000, 'service_fee' => 0,
                            'net_income' => 329000, 'etd' => '2-3 day',
                        ],
                    ],
                    'calculate_cargo' => [],
                    'calculate_instant' => [],
                ],
            ]),
            '*/order/api/v1/orders/store' => Http::response([
                'meta' => ['message' => 'Success Create New Order', 'code' => 201, 'status' => 'success'],
                'data' => ['order_id' => 9999, 'order_no' => 'KOMTESTORDER0001'],
            ], 201),
            '*/order/api/v1/pickup/request' => Http::response([
                'meta' => ['message' => 'Success Request Pickup', 'code' => 201, 'status' => 'success'],
                'data' => [[
                    'status' => 'success',
                    'order_no' => 'KOMTESTORDER0001',
                    'awb' => 'KOMERKOMTESTAWB001',
                ]],
            ], 201),
            '*/order/api/v1/orders/print-label*' => Http::response([
                'meta' => ['message' => 'Generate Print Label success', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'path' => '/storage/label-20-12-2026-00-00-00000000000.pdf',
                    'base_64' => base64_encode('%PDF-1.4 fake label'),
                ],
            ]),
            '*/order/api/v1/orders/cancel' => Http::response([
                'meta' => ['message' => 'success cancel order', 'code' => 200, 'status' => 'success'],
                'data' => null,
            ]),
            '*/order/api/v1/orders/history-airway-bill*' => Http::response([
                'meta' => ['message' => 'success get data', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'airway_bill' => 'KOMERKOMTESTAWB001',
                    'last_status' => 'in_transit',
                    'history' => [
                        ['desc' => 'Package picked up', 'date' => '2026-12-20 20:00:00', 'code' => 'PU', 'status' => 'picked_up'],
                        ['desc' => 'Package in transit', 'date' => '2026-12-20 22:00:00', 'code' => 'IT', 'status' => 'in_transit'],
                    ],
                ],
            ]),
        ], $overrides));
    }

    private function bookPickup(User $user, Team $team, Store $store, Order $order): void
    {
        $this->actingAs($user)
            ->post($this->pickupUrl($team, $store, $order), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHas('success');
    }

    private function pickupUrl(Team $team, Store $store, Order $order): string
    {
        return route('teams.stores.orders.fulfillment.pickup', ['team' => $team, 'store' => $store, 'order' => $order]);
    }

    /** @return array{0: User, 1: Team, 2: Store} */
    private function ownerTeamStore(string $suffix): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'Store '.$suffix, 'slug' => 'store-'.$suffix]);

        return [$user, $team, $store];
    }

    /** @return array{0: User, 1: Team, 2: Store, 3: Order} */
    private function paidOrder(string $courier = 'jne', string $service = 'REG'): array
    {
        [$user, $team, $store] = $this->ownerTeamStore('main');
        $store->update([
            'status' => 'active',
            'settings' => ['shipping' => [
                'origin_destination_id' => 31711,
                'origin_destination_name' => 'Gambir, Jakarta Pusat',
                'pickup_name' => 'Gudang Nuvora',
                'pickup_phone' => '6281234567890',
                'pickup_address' => 'Jl. Merdeka No. 1, Gambir, Jakarta Pusat',
            ]],
        ]);

        $customer = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Andi Pratama',
            'email' => 'andi@example.com', 'password' => 'StrongPassword123!',
            'phone' => '081234567890',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id, 'name' => 'Linen Relaxed Blouse',
            'slug' => 'linen-relaxed-blouse', 'status' => 'active',
            'price' => 329000, 'weight_grams' => 1000,
            'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 5,
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-4B-TEST',
            'status' => 'processing',
            'payment_status' => 'paid',
            'customer_name' => 'Andi Pratama',
            'customer_email' => 'andi@example.com',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jl. Sukamaju No. 2',
            'shipping_city' => 'Bandung',
            'shipping_province' => 'Jawa Barat',
            'shipping_postal_code' => '40121',
            'shipping_destination_id' => 40121,
            'shipping_destination_label' => 'SUKAMAJU, CIBEUNYING KIDUL, BANDUNG',
            'shipping_provider' => 'rajaongkir',
            'shipping_courier' => $courier,
            'shipping_service' => $service,
            'shipping_weight_grams' => 1000,
            'currency' => 'IDR',
            'subtotal' => 329000,
            'shipping_amount' => 18000,
            'discount_amount' => 0,
            'total' => 347000,
            'placed_at' => now(),
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Ivory / S',
            'sku' => 'LINEN-IVORY-S',
            'price' => 329000,
            'is_active' => true,
        ]);
        $order->items()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Linen Relaxed Blouse',
            'variant_name' => 'Ivory / S',
            'sku' => 'LINEN-IVORY-S',
            'quantity' => 1,
            'unit_price' => 329000,
            'line_total' => 329000,
        ]);

        return [$user, $team, $store, $order];
    }
}
