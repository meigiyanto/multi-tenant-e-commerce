<?php

namespace Tests\Feature\Shipping;

use App\Enums\TeamRole;
use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\Shipping\KomerceCourierMap;
use App\Support\IndonesianPhoneNumber;
use App\Support\Shipping\FulfillmentProviderManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FulfillmentStage4aTest extends TestCase
{
    use RefreshDatabase;

    public function test_shipment_events_cannot_cross_store_tenants(): void
    {
        [$storeA, $orderA, $shipmentA] = $this->storeOrderShipment('a');
        [$storeB, $orderB, $shipmentB] = $this->storeOrderShipment('b');

        $event = ShipmentEvent::query()->create([
            'store_id' => $storeA->id,
            'order_id' => $orderA->id,
            'shipment_id' => $shipmentA->id,
            'status' => 'picked_up',
            'description' => 'Courier picked up the parcel',
            'payload' => ['source' => 'test'],
            'occurred_at' => now(),
        ]);

        $this->assertSame($shipmentA->id, $event->shipment->id);
        $this->assertSame([$event->id], $shipmentA->events->pluck('id')->all());

        // An event in store A pointing at store B's shipment is rejected by
        // the composite foreign key, not just by application checks.
        $this->expectException(QueryException::class);
        ShipmentEvent::query()->create([
            'store_id' => $storeA->id,
            'order_id' => $orderA->id,
            'shipment_id' => $shipmentB->id,
            'status' => 'picked_up',
            'occurred_at' => now(),
        ]);
    }

    public function test_manual_shipment_keeps_provider_columns_null(): void
    {
        [, , $shipment] = $this->storeOrderShipment('manual');

        $this->assertNull($shipment->provider);
        $this->assertNull($shipment->provider_order_no);
        $this->assertNull($shipment->label_url);
        $this->assertNull($shipment->provider_status);
        $this->assertNull($shipment->booked_at);
        $this->assertNull($shipment->pickup_scheduled_at);
        $this->assertNull($shipment->cancelled_at);
    }

    public function test_provider_order_number_is_unique_per_provider(): void
    {
        [, , $shipmentA] = $this->storeOrderShipment('one');
        [, , $shipmentB] = $this->storeOrderShipment('two');

        $shipmentA->update(['provider' => 'komerce', 'provider_order_no' => 'KOM123']);

        $this->expectException(QueryException::class);
        $shipmentB->update(['provider' => 'komerce', 'provider_order_no' => 'KOM123']);
    }

    public function test_komerce_courier_mapping_marks_pos_and_tiki_unsupported(): void
    {
        $map = new KomerceCourierMap;

        $this->assertSame('JNE', $map->providerCourier('jne'));
        $this->assertSame('SICEPAT', $map->providerCourier('sicepat'));
        $this->assertSame('J&T', $map->providerCourier('jnt'));
        $this->assertTrue($map->supportsFulfillment('jne'));

        // Quoted at checkout via RajaOngkir rates, but not Komerce delivery
        // couriers: explicitly unsupported, never silently mapped.
        $this->assertNull($map->providerCourier('pos'));
        $this->assertNull($map->providerCourier('tiki'));
        $this->assertFalse($map->supportsFulfillment('pos'));
        $this->assertFalse($map->supportsFulfillment('tiki'));
        $this->assertContains('pos', $map->unsupportedCouriers());
        $this->assertContains('tiki', $map->unsupportedCouriers());
        $this->assertFalse($map->supportsFulfillment('unknown-courier'));
    }

    public function test_unconfigured_fulfillment_driver_fails_friendly(): void
    {
        $manager = app(FulfillmentProviderManager::class);

        try {
            $manager->default();
            $this->fail('Expected FulfillmentUnavailableException');
        } catch (FulfillmentUnavailableException $exception) {
            $this->assertStringContainsString('manual', $exception->getMessage());
        }

        $this->expectException(FulfillmentUnavailableException::class);
        $manager->driver('does-not-exist');
    }

    public function test_indonesian_phone_normalization(): void
    {
        $this->assertSame('081234567890', IndonesianPhoneNumber::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', IndonesianPhoneNumber::normalize('+62 812 3456 7890'));
        $this->assertSame('6281234567890', IndonesianPhoneNumber::normalize('6281234567890'));
        $this->assertNull(IndonesianPhoneNumber::normalize('12345'));
        $this->assertNull(IndonesianPhoneNumber::normalize(''));
        $this->assertNull(IndonesianPhoneNumber::normalize(null));
    }

    public function test_pickup_settings_are_saved_and_phone_is_normalized(): void
    {
        [$user, $team, $store] = $this->ownerTeamStore();

        $this->actingAs($user)
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), $this->settingsPayload([
                'shipping' => [
                    'origin_destination_id' => 31711,
                    'origin_destination_name' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110',
                    'pickup_name' => 'Gudang Nuvora',
                    'pickup_phone' => '+62 812-3456-7890',
                    'pickup_address' => 'Jl. Merdeka No. 1, Gambir, Jakarta Pusat',
                ],
            ]))
            ->assertRedirect(route('teams.stores.show', ['team' => $team, 'store' => $store]));

        $fresh = $store->fresh();
        $this->assertTrue($fresh->hasPickupSettings());
        $this->assertSame('6281234567890', $fresh->pickupSettings()['phone']);
        $this->assertSame('Gudang Nuvora', $fresh->pickupSettings()['name']);
    }

    public function test_partial_pickup_settings_are_rejected(): void
    {
        [$user, $team, $store] = $this->ownerTeamStore();

        $this->actingAs($user)
            ->from(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), $this->settingsPayload([
                'shipping' => ['pickup_name' => 'Gudang Nuvora'],
            ]))
            ->assertSessionHasErrors(['shipping.pickup_phone', 'shipping.pickup_address']);

        $this->assertFalse($store->fresh()->hasPickupSettings());
    }

    public function test_invalid_pickup_phone_is_rejected(): void
    {
        [$user, $team, $store] = $this->ownerTeamStore();

        $this->actingAs($user)
            ->from(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), $this->settingsPayload([
                'shipping' => [
                    'pickup_name' => 'Gudang Nuvora',
                    'pickup_phone' => '12345',
                    'pickup_address' => 'Jl. Merdeka No. 1',
                ],
            ]))
            ->assertSessionHasErrors('shipping.pickup_phone');

        $this->assertFalse($store->fresh()->hasPickupSettings());
    }

    public function test_dashboard_warns_until_pickup_settings_are_complete(): void
    {
        [$user, $team, $store] = $this->ownerTeamStore();

        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('setupWarnings', fn ($warnings): bool => collect($warnings)->contains('key', 'shipping_pickup')),
            );

        $settings = $store->settings ?? [];
        data_set($settings, 'shipping.pickup_name', 'Gudang Nuvora');
        data_set($settings, 'shipping.pickup_phone', '081234567890');
        data_set($settings, 'shipping.pickup_address', 'Jl. Merdeka No. 1');
        $store->update(['settings' => $settings]);

        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('setupWarnings', fn ($warnings): bool => ! collect($warnings)->contains('key', 'shipping_pickup')),
            );
    }

    /** @return array{0: User, 1: Team, 2: Store} */
    private function ownerTeamStore(): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'Main Store', 'slug' => 'main-store']);

        return [$user, $team, $store];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Main Store',
            'slug' => 'main-store',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'primary_color' => '#111111',
            'accent_color' => '#f5f5f5',
        ], $overrides);
    }

    /** @return array{0: Store, 1: Order, 2: Shipment} */
    private function storeOrderShipment(string $suffix): array
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create([
            'name' => 'Shop '.$suffix, 'slug' => 'shop-'.$suffix, 'status' => 'active',
        ]);
        $customer = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Customer '.$suffix,
            'email' => 'customer-'.$suffix.'@example.com',
            'password' => 'StrongPassword123!', 'phone' => '08123456789',
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-4A-'.strtoupper($suffix),
            'status' => 'processing',
            'payment_status' => 'paid',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08123456789',
            'shipping_address' => 'Jl. Merdeka No. 1',
            'shipping_city' => 'Jakarta Pusat',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '10110',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 18000,
            'discount_amount' => 0,
            'total' => 118000,
            'placed_at' => now(),
        ]);
        $shipment = Shipment::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'courier' => 'jne',
            'service' => 'REG',
            'tracking_number' => 'JNE202612200001',
            'status' => Shipment::STATUS_SHIPPED,
            'shipped_at' => now(),
        ]);

        return [$store, $order, $shipment];
    }
}
