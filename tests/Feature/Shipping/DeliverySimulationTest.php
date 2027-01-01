<?php

namespace Tests\Feature\Shipping;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Team;
use App\Services\Shipping\DeliverySimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * SIMULASI/DUMMY delivery chain: booking -> pickup -> in transit ->
 * out for delivery -> delivered with POD, all through the real Komerce
 * webhook path. No courier API and no key involved.
 */
class DeliverySimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.fulfillment.providers.komerce.webhook_secret' => 'test-webhook-secret',
        ]);
        Queue::fake();
    }

    public function test_simulation_walks_full_chain_to_delivered_with_pod(): void
    {
        $this->artisan('shipping:simulate-delivery', ['--fresh' => true, '--all' => true])
            ->assertSuccessful();

        $order = Order::query()->where('order_number', 'like', 'SIM-%')->firstOrFail();
        $shipment = Shipment::query()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->delivered_at);
        $this->assertNotNull($order->complaint_until);
        $this->assertTrue($order->complaint_until->greaterThan($order->delivered_at));
        $this->assertSame(Shipment::STATUS_DELIVERED, $shipment->status);
        $this->assertStringStartsWith('SIMAWB', (string) $shipment->tracking_number);
        $this->assertNotNull($shipment->pod_receiver_name);
        $this->assertNotNull($shipment->pod_received_at);
        $this->assertNotNull($shipment->pod_note);

        $statuses = $shipment->events()->pluck('status')->all();
        foreach (['shipped', 'in_transit', 'out_for_delivery', 'delivered'] as $status) {
            $this->assertContains($status, $statuses);
        }
        // Every event arrived through the webhook path.
        foreach ($shipment->events as $event) {
            $this->assertSame('webhook', $event->payload['source'] ?? null);
        }
    }

    public function test_simulation_steps_are_ordered_and_resumable(): void
    {
        $simulation = app(DeliverySimulationService::class);
        $order = $simulation->ensureDemoOrder(fresh: true);

        $this->assertSame('booking', $simulation->nextStep($order));
        $simulation->runStep($order, 'booking');
        $this->assertSame('pickup', $simulation->nextStep($order->refresh()));

        try {
            $simulation->runStep($order, 'delivered');
            $this->fail('Skipping steps must be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('pickup', $exception->getMessage());
        }

        $simulation->runStep($order, 'pickup');
        $this->assertSame('shipped', $order->refresh()->status);
    }

    public function test_simulated_delivery_without_pod_is_rejected_by_webhook(): void
    {
        $simulation = app(DeliverySimulationService::class);
        $order = $simulation->ensureDemoOrder(fresh: true);
        foreach (['booking', 'pickup', 'transit', 'out_for_delivery'] as $step) {
            $simulation->runStep($order, $step);
        }
        $shipment = $simulation->simulationShipment($order->refresh());

        // Delivered status with no POD evidence: rejected, nothing moves.
        $this->postJson('/webhooks/komerce/test-webhook-secret', [
            'order_no' => $shipment->provider_order_no,
            'cnote' => $shipment->tracking_number,
            'status' => 'Selesai',
            'simulation' => true,
        ])->assertOk();

        $this->assertSame(Shipment::STATUS_OUT_FOR_DELIVERY, $shipment->refresh()->status);
        $this->assertSame('shipped', $order->refresh()->status);
        $this->assertNull($shipment->pod_receiver_name);

        // The proper step carries POD and succeeds.
        $simulation->runStep($order, 'delivered');
        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertNotNull($shipment->refresh()->pod_receiver_name);
    }

    public function test_second_different_pod_never_overwrites_the_first(): void
    {
        $this->artisan('shipping:simulate-delivery', ['--fresh' => true, '--all' => true])
            ->assertSuccessful();

        $order = Order::query()->where('order_number', 'like', 'SIM-%')->firstOrFail();
        $shipment = Shipment::query()->where('order_id', $order->id)->firstOrFail();
        $firstReceiver = $shipment->pod_receiver_name;

        $this->postJson('/webhooks/komerce/test-webhook-secret', [
            'order_no' => $shipment->provider_order_no,
            'cnote' => $shipment->tracking_number,
            'status' => 'Selesai',
            'simulation' => true,
            'pod_receiver_name' => 'Orang Lain',
            'pod_note' => 'POD kedua',
        ])->assertOk();

        $this->assertSame($firstReceiver, $shipment->refresh()->pod_receiver_name);
        $this->assertSame(1, $shipment->events()->where('status', 'delivered')->count());
    }

    public function test_customer_confirms_receipt_only_after_delivered_and_only_own_order(): void
    {
        $simulation = app(DeliverySimulationService::class);
        $order = $simulation->ensureDemoOrder(fresh: true);
        $store = $order->store;
        $customer = $order->customer;

        // Not delivered yet: confirmation refused.
        $this->actingAs($customer, 'customer')
            ->post($this->storefrontUrl($store, '/account/orders/'.$order->order_number.'/confirm-receipt'))
            ->assertSessionHasErrors('order');
        $this->assertNull($order->refresh()->customer_confirmed_at);

        foreach (array_keys(DeliverySimulationService::STEPS) as $step) {
            $simulation->runStep($order, $step);
        }

        $this->actingAs($customer, 'customer')
            ->post($this->storefrontUrl($store, '/account/orders/'.$order->order_number.'/confirm-receipt'))
            ->assertRedirect();
        $this->assertNotNull($order->refresh()->customer_confirmed_at);

        // Another tenant's customer cannot confirm this order.
        $otherTeam = Team::query()->create(['name' => 'Other', 'slug' => 'other-team']);
        $otherStore = Store::query()->create([
            'team_id' => $otherTeam->id, 'name' => 'Other Store',
            'slug' => 'other-store', 'status' => 'active',
        ]);
        $otherCustomer = Customer::query()->create([
            'store_id' => $otherStore->id, 'name' => 'Penyusup',
            'email' => 'penyusup@example.test', 'password' => 'StrongPassword123!',
            'phone' => '081200000000',
        ]);
        $otherCustomer->forceFill(['email_verified_at' => now()])->save();
        $confirmedAt = $order->customer_confirmed_at;

        $response = $this->actingAs($otherCustomer, 'customer')
            ->post($this->storefrontUrl($store, '/account/orders/'.$order->order_number.'/confirm-receipt'));
        $this->assertContains($response->getStatusCode(), [302, 403, 404]);
        $this->assertEquals($confirmedAt, $order->refresh()->customer_confirmed_at);
    }

    private function storefrontUrl(Store $store, string $path): string
    {
        return 'http://'.$store->slug.'.localhost'.$path;
    }
}
