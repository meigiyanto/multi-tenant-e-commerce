<?php

namespace Tests\Feature\Shipping;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\NotificationDelivery;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Stage 4c: Komerce status webhook + polling reconciliation.
 *
 * Webhook payload shape {order_no, cnote, status} and the Indonesian
 * statuses come from the official Komerce documentation; no signature
 * scheme is documented there, so the endpoint relies on a shared secret
 * in the URL path. Everything here runs against Http::fake — no real
 * API call and no real key.
 */
class FulfillmentStage4cTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.fulfillment.providers.komerce.api_key' => 'test-sandbox-key',
            'shipping.fulfillment.providers.komerce.base_url' => 'https://api-sandbox.collaborator.komerce.id',
            'shipping.fulfillment.providers.komerce.webhook_secret' => 'test-webhook-secret',
        ]);
        Queue::fake();
    }

    public function test_webhook_picked_up_marks_order_shipped_and_notifies_once(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001',
            'cnote' => 'KOMERKOMTESTAWB001',
            'status' => 'Dijemput',
        ])->assertOk()->assertJson(['received' => true]);

        $shipment->refresh();
        $order->refresh();
        $this->assertSame(Shipment::STATUS_SHIPPED, $shipment->status);
        $this->assertSame('Dijemput', $shipment->provider_status);
        $this->assertNotNull($shipment->shipped_at);
        $this->assertSame('shipped', $order->status);
        $this->assertNotNull($order->shipped_at);
        $this->assertSame('KOMERKOMTESTAWB001', $order->shipping_tracking_number);
        $this->assertSame(1, $shipment->events()->where('status', 'shipped')->count());
        $this->assertSame(2, NotificationDelivery::query()
            ->where('order_id', $order->id)->where('event', 'order_shipped')->count());
    }

    public function test_duplicate_webhook_is_idempotent(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();
        $payload = [
            'order_no' => 'KOMTESTORDER0001',
            'cnote' => 'KOMERKOMTESTAWB001',
            'status' => 'Selesai',
        ];

        $this->postJson($this->webhookUrl(), $payload)->assertOk();
        $this->postJson($this->webhookUrl(), $payload)->assertOk();
        $this->postJson($this->webhookUrl(), $payload)->assertOk();

        $shipment->refresh();
        $order->refresh();
        $this->assertSame(Shipment::STATUS_DELIVERED, $shipment->status);
        $this->assertSame('delivered', $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame(1, $shipment->events()->where('status', 'delivered')->count());
        $this->assertSame(2, NotificationDelivery::query()
            ->where('order_id', $order->id)->where('event', 'order_delivered')->count());
        $this->assertSame(0, NotificationDelivery::query()
            ->where('order_id', $order->id)->where('event', 'order_shipped')->count());
    }

    public function test_webhook_requires_the_shared_secret(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();
        $payload = ['order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Selesai'];

        $this->postJson('/webhooks/komerce/wrong-secret', $payload)->assertUnauthorized();

        config(['shipping.fulfillment.providers.komerce.webhook_secret' => null]);
        $this->postJson($this->webhookUrl(), $payload)->assertUnauthorized();

        $this->assertSame('processing', $order->refresh()->status);
        $this->assertSame(0, $shipment->events()->count());
    }

    public function test_unknown_order_webhook_is_acknowledged_without_leaking_or_changing_anything(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMDOESNOTEXIST',
            'cnote' => 'NOPE123',
            'status' => 'Selesai',
        ])->assertOk()->assertJson(['received' => true]);

        // Mismatched order_no/AWB pair must not touch the real shipment.
        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001',
            'cnote' => 'SOMEONEELSESAWB',
            'status' => 'Selesai',
        ])->assertOk();

        $this->assertSame('processing', $order->refresh()->status);
        $this->assertSame(Shipment::STATUS_PICKUP_SCHEDULED, $shipment->refresh()->status);
        $this->assertSame(0, $shipment->events()->count());
    }

    public function test_unknown_provider_status_is_recorded_without_changing_the_order(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001',
            'cnote' => 'KOMERKOMTESTAWB001',
            'status' => 'Status Aneh Baru',
        ])->assertOk();

        $shipment->refresh();
        $this->assertSame(Shipment::STATUS_PICKUP_SCHEDULED, $shipment->status);
        $this->assertSame('Status Aneh Baru', $shipment->provider_status);
        $this->assertSame('processing', $order->refresh()->status);
        $this->assertSame(1, $shipment->events()->where('status', 'provider_update')->count());
    }

    public function test_out_of_order_webhook_never_moves_order_backwards(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Dikirim',
        ])->assertOk();
        $this->assertSame('shipped', $order->refresh()->status);
        $this->assertSame(Shipment::STATUS_IN_TRANSIT, $shipment->refresh()->status);

        // Late 'Diajukan'/'Dibatalkan' must not undo the shipment.
        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Diajukan',
        ])->assertOk();
        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Dibatalkan',
        ])->assertOk();

        $this->assertSame('shipped', $order->refresh()->status);
        $this->assertSame(Shipment::STATUS_IN_TRANSIT, $shipment->refresh()->status);
        $this->assertNull($shipment->cancelled_at);
    }

    public function test_cancelled_webhook_before_pickup_returns_order_to_processing(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Dibatalkan',
        ])->assertOk();

        $shipment->refresh();
        $order->refresh();
        $this->assertSame(Shipment::STATUS_CANCELLED, $shipment->status);
        $this->assertNotNull($shipment->cancelled_at);
        $this->assertSame('processing', $order->status);
        $this->assertNull($order->shipping_tracking_number);
    }

    public function test_webhook_only_touches_the_owning_tenants_shipment(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment('main');
        [, $otherStore, $otherOrder, $otherShipment] = $this->bookedShipment('other', 'KOMTESTORDER0002', 'KOMERKOMTESTAWB002');

        $this->postJson($this->webhookUrl(), [
            'order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Selesai',
        ])->assertOk();

        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertSame('processing', $otherOrder->refresh()->status);
        $this->assertSame(Shipment::STATUS_PICKUP_SCHEDULED, $otherShipment->refresh()->status);
        $this->assertSame(0, $otherShipment->events()->count());
        $this->assertSame($store->id, $shipment->refresh()->store_id);
        $this->assertNotSame($store->id, $otherStore->id);
    }

    public function test_reconcile_command_polls_provider_and_advances_status(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();
        $this->fakeHistory('Selesai', [
            ['desc' => 'Package picked up', 'date' => '2026-12-20 20:00:00', 'code' => 'PU', 'status' => 'Dijemput'],
            ['desc' => 'Package delivered', 'date' => '2026-12-22 10:00:00', 'code' => 'DL', 'status' => 'Selesai'],
        ]);

        $this->artisan('shipments:reconcile-status')->assertSuccessful();

        $shipment->refresh();
        $order->refresh();
        $this->assertSame(Shipment::STATUS_DELIVERED, $shipment->status);
        $this->assertSame('Selesai', $shipment->provider_status);
        $this->assertSame('delivered', $order->status);
        $this->assertSame(2, NotificationDelivery::query()
            ->where('order_id', $order->id)->where('event', 'order_delivered')->count());

        // Second run: terminal shipments are not polled again.
        Http::fake();
        $this->artisan('shipments:reconcile-status')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_reconcile_without_api_key_is_a_no_op(): void
    {
        [, $store, $order, $shipment] = $this->bookedShipment();
        config(['shipping.fulfillment.providers.komerce.api_key' => null]);
        Http::fake();

        $this->artisan('shipments:reconcile-status')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame('processing', $order->refresh()->status);
    }

    private function webhookUrl(): string
    {
        return '/webhooks/komerce/test-webhook-secret';
    }

    /** @param list<array<string, string>> $history */
    private function fakeHistory(string $lastStatus, array $history): void
    {
        Http::fake([
            '*/order/api/v1/orders/history-airway-bill*' => Http::response([
                'meta' => ['message' => 'success get data', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'airway_bill' => 'KOMERKOMTESTAWB001',
                    'last_status' => $lastStatus,
                    'history' => $history,
                ],
            ]),
        ]);
    }

    /** @return array{0: User, 1: Store, 2: Order, 3: Shipment} */
    private function bookedShipment(
        string $suffix = 'main',
        string $providerOrderNo = 'KOMTESTORDER0001',
        string $awb = 'KOMERKOMTESTAWB001',
    ): array {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'Store '.$suffix, 'slug' => 'store-'.$suffix]);
        $store->update(['status' => 'active']);

        $customer = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Andi Pratama',
            'email' => 'andi-'.$suffix.'@example.com', 'password' => 'StrongPassword123!',
            'phone' => '081234567890',
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-4C-'.strtoupper($suffix),
            'status' => 'processing',
            'payment_status' => 'paid',
            'customer_name' => 'Andi Pratama',
            'customer_email' => 'andi-'.$suffix.'@example.com',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jl. Sukamaju No. 2',
            'shipping_city' => 'Bandung',
            'shipping_province' => 'Jawa Barat',
            'shipping_postal_code' => '40121',
            'shipping_destination_id' => 40121,
            'shipping_provider' => 'rajaongkir',
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
            'shipping_tracking_number' => $awb,
            'shipping_weight_grams' => 1000,
            'currency' => 'IDR',
            'subtotal' => 329000,
            'shipping_amount' => 18000,
            'discount_amount' => 0,
            'total' => 347000,
            'placed_at' => now(),
        ]);
        $shipment = Shipment::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'provider' => 'komerce',
            'provider_order_no' => $providerOrderNo,
            'courier' => 'jne',
            'service' => 'REG',
            'tracking_number' => $awb,
            'status' => Shipment::STATUS_PICKUP_SCHEDULED,
            'provider_status' => 'Diajukan',
            'booked_at' => now()->subHours(2),
            'pickup_scheduled_at' => now()->addHour(),
        ]);

        return [$user, $store, $order, $shipment];
    }
}
