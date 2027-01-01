<?php

namespace Tests\Feature\Credentials;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\StoreCredential;
use App\Models\Team;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\Shipping\ShippingQuoteService;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Stage 5: per-merchant credentials. Every key here is a dummy; provider
 * traffic is Http::fake only. The platform fallback is configured so each
 * test can prove whether the store's own keys or the platform keys were
 * used, and that the fallback is explicit rather than silent.
 */
class StoreCredentialsStage5Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.enabled' => ['midtrans'],
            'payments.default' => 'midtrans',
            'payments.gateways.midtrans.server_key' => 'SB-platform-server-key',
            'payments.gateways.midtrans.client_key' => 'SB-platform-client-key',
            'payments.gateways.midtrans.signature_secret_key' => 'platform-signature-secret',
            'payments.gateways.midtrans.production' => false,
            'shipping.provider' => 'rajaongkir',
            'shipping.providers.rajaongkir.api_key' => 'platform-rajaongkir-key',
            'shipping.providers.rajaongkir.base_url' => 'https://rajaongkir.komerce.id/api/v1',
            'shipping.fulfillment.provider' => 'komerce',
            'shipping.fulfillment.providers.komerce.api_key' => 'platform-komerce-key',
            'shipping.fulfillment.providers.komerce.base_url' => 'https://api-sandbox.collaborator.komerce.id',
            'shipping.fulfillment.providers.komerce.webhook_secret' => 'platform-webhook-secret-123',
        ]);
        Storage::fake('local');
    }

    public function test_credentials_are_encrypted_at_rest_and_never_sent_to_the_settings_page(): void
    {
        [$user, $team, $store] = $this->ownerStore('enc');

        $this->actingAs($user)
            ->patch($this->credentialsUrl($team, $store, 'midtrans'), [
                'midtrans_server_key' => 'test-midtrans-server-store-secret-1',
                'midtrans_client_key' => 'test-midtrans-client-store-secret-1',
                'midtrans_signature_secret_key' => 'store-signature-secret-1',
                'midtrans_production' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $raw = DB::table('store_credentials')->where('store_id', $store->id)->first();
        foreach (['midtrans_server_key', 'midtrans_client_key', 'midtrans_signature_secret_key'] as $column) {
            $this->assertNotNull($raw->{$column});
            $this->assertStringNotContainsString('store-secret-1', $raw->{$column});
            $this->assertStringNotContainsString('store-signature-secret-1', $raw->{$column});
        }
        $this->assertSame('test-midtrans-server-store-secret-1', $store->credentials()->first()->midtrans_server_key);

        $this->actingAs($user)
            ->get(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/settings')
                ->where('store.credentials.midtrans.source', 'store')
                ->where('store.credentials.midtrans.configured', true)
                ->where('store.credentials.midtrans.production', false)
                ->where('store.credentials.rajaongkir.source', 'platform'))
            ->assertDontSee('test-midtrans-server-store-secret-1')
            ->assertDontSee('test-midtrans-client-store-secret-1')
            ->assertDontSee('store-signature-secret-1');
    }

    public function test_another_tenant_cannot_read_update_or_delete_credentials(): void
    {
        [, $team, $store] = $this->ownerStore('victim');
        $this->storeMidtrans($store);
        [$otherUser] = $this->ownerStore('other');

        $this->actingAs($otherUser)
            ->get(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->assertForbidden();
        $this->actingAs($otherUser)
            ->patch($this->credentialsUrl($team, $store, 'midtrans'), [
                'midtrans_server_key' => 'test-midtrans-server-attacker-key',
                'midtrans_client_key' => 'test-midtrans-client-attacker-key',
                'midtrans_signature_secret_key' => 'attacker-signature-secret',
                'midtrans_production' => '0',
            ])
            ->assertForbidden();
        $this->actingAs($otherUser)
            ->delete($this->credentialsUrl($team, $store, 'midtrans'))
            ->assertForbidden();

        $this->assertSame('test-midtrans-server-store-key', $store->credentials()->first()->midtrans_server_key);
    }

    public function test_a_team_member_without_update_permission_cannot_change_credentials(): void
    {
        [, $team, $store] = $this->ownerStore('member');
        $member = User::factory()->create();
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);

        $this->actingAs($member)
            ->patch($this->credentialsUrl($team, $store, 'shipping'), [
                'komerce_api_key' => 'member-komerce-key-123',
            ])
            ->assertForbidden();

        $this->assertNull($store->credentials()->first());
    }

    public function test_first_midtrans_save_requires_the_whole_group_and_rotation_keeps_blank_fields(): void
    {
        [$user, $team, $store] = $this->ownerStore('rotate');

        $this->actingAs($user)
            ->patch($this->credentialsUrl($team, $store, 'midtrans'), [
                'midtrans_server_key' => 'test-midtrans-server-only-this-one',
                'midtrans_production' => '0',
            ])
            ->assertSessionHasErrors(['midtrans_client_key']);
        $this->assertNull($store->credentials()->first()?->midtrans_server_key);

        $this->storeMidtrans($store);
        $this->actingAs($user)
            ->patch($this->credentialsUrl($team, $store, 'midtrans'), [
                'midtrans_server_key' => 'test-midtrans-server-rotated-key',
                'midtrans_production' => '0',
            ])
            ->assertSessionHasNoErrors();

        $credentials = $store->credentials()->first();
        $this->assertSame('test-midtrans-server-rotated-key', $credentials->midtrans_server_key);
        $this->assertSame('test-midtrans-client-store-key', $credentials->midtrans_client_key);
        $this->assertSame('store-signature-secret', $credentials->midtrans_signature_secret_key);
    }

    public function test_deleting_a_group_returns_to_the_explicit_platform_fallback(): void
    {
        [$user, $team, $store] = $this->ownerStore('delete');
        $this->storeMidtrans($store);

        $this->actingAs($user)
            ->delete($this->credentialsUrl($team, $store, 'midtrans'))
            ->assertRedirect();

        $resolved = app(StoreCredentialResolver::class)->midtrans($store->fresh());
        $this->assertSame(StoreCredentialResolver::SOURCE_PLATFORM, $resolved['source']);
        $this->assertSame('SB-platform-server-key', $resolved['server_key']);
        $this->assertNull($store->credentials()->first()->midtrans_server_key);
    }

    public function test_snap_uses_the_store_server_key_and_mode_and_resolves_its_client_key(): void
    {
        [, , $store] = $this->ownerStore('snap');
        $this->storeMidtrans($store, production: true);
        $order = $this->pendingOrder($store);
        Http::fake([
            'https://app.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.midtrans.com/snap/v2/vtweb/snap-token',
            ]),
        ]);

        $transaction = app(PaymentService::class)->start($order);

        $this->assertNotNull($transaction->redirect_url);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://app.midtrans.com/snap/v1/transactions'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-midtrans-server-store-key:')));

        // The redirect flow never sends the client key anywhere, but the
        // resolver must select the store's pair as one group.
        $resolved = app(StoreCredentialResolver::class)->midtrans($store);
        $this->assertSame('test-midtrans-client-store-key', $resolved['client_key']);
        $this->assertSame(StoreCredentialResolver::SOURCE_STORE, $resolved['source']);
        $this->assertTrue($resolved['production']);
    }

    public function test_snap_falls_back_to_platform_keys_when_the_store_has_none(): void
    {
        [, , $store] = $this->ownerStore('snapfallback');
        $order = $this->pendingOrder($store);
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
            ]),
        ]);

        app(PaymentService::class)->start($order);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader(
            'Authorization',
            'Basic '.base64_encode('SB-platform-server-key:'),
        ));
    }

    public function test_midtrans_notification_signature_uses_the_store_secret_not_the_platform_one(): void
    {
        Queue::fake();
        [, , $store] = $this->ownerStore('notify');
        $this->storeMidtrans($store);
        $order = $this->pendingOrder($store);
        $transaction = $this->pendingTransaction($store, $order);

        $payload = $this->notificationPayload($transaction, 'platform-signature-secret');
        // Invalid signatures are acknowledged-and-ignored so Midtrans
        // stops retrying, but nothing is applied.
        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true, 'ignored' => true]);
        $this->assertSame('pending', $transaction->fresh()->status);

        $payload = $this->notificationPayload($transaction, 'store-signature-secret');
        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true]);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_midtrans_notification_falls_back_to_the_platform_secret(): void
    {
        Queue::fake();
        [, , $store] = $this->ownerStore('notifyfallback');
        $order = $this->pendingOrder($store);
        $transaction = $this->pendingTransaction($store, $order);

        $this->postJson(
            route('payments.midtrans.notification'),
            $this->notificationPayload($transaction, 'platform-signature-secret'),
        )->assertOk();

        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_payment_reconciliation_uses_the_store_server_key(): void
    {
        Queue::fake();
        [, , $store] = $this->ownerStore('reconcile');
        $this->storeMidtrans($store);
        $order = $this->pendingOrder($store, placedMinutesAgo: 10);
        $transaction = $this->pendingTransaction($store, $order);
        $transaction->forceFill(['updated_at' => now()->subMinutes(10)])->save();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'status_code' => '200',
                'order_id' => $transaction->gateway_order_id,
                'transaction_id' => 'midtrans-store-transaction',
                'transaction_status' => 'settlement',
                'gross_amount' => '115000.00',
                'currency' => 'IDR',
            ]),
        ]);

        $this->assertSame(1, app(PaymentService::class)->reconcilePendingTransactions());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader(
            'Authorization',
            'Basic '.base64_encode('test-midtrans-server-store-key:'),
        ));
        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_komerce_booking_uses_the_store_api_key(): void
    {
        [$user, $team, $store, $order] = $this->paidOrder('booking');
        $store->credentials()->create(['komerce_api_key' => 'store-komerce-key-123']);
        $this->fakeKomerce();

        $this->actingAs($user)
            ->post(route('teams.stores.orders.fulfillment.pickup', ['team' => $team, 'store' => $store, 'order' => $order]), [
                'pickup_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
                'vehicle' => 'Motor',
            ])
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/order/api/v1/orders/store')
            && $request->hasHeader('x-api-key', 'store-komerce-key-123'));
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('x-api-key', 'platform-komerce-key'));
    }

    public function test_komerce_webhook_uses_the_store_secret_and_rejects_the_platform_url(): void
    {
        Queue::fake();
        [, , $store, $order] = $this->paidOrder('webhook');
        $store->credentials()->create(['komerce_webhook_secret' => 'store-webhook-secret-456']);
        $shipment = $this->bookedShipment($store, $order);
        $payload = ['order_no' => 'KOMTESTORDER0001', 'cnote' => 'KOMERKOMTESTAWB001', 'status' => 'Dijemput'];

        // Platform URL + platform secret must not drive a store that has
        // its own webhook secret.
        $this->postJson('/webhooks/komerce/platform-webhook-secret-123', $payload)
            ->assertStatus(401);
        $this->assertSame(Shipment::STATUS_PICKUP_SCHEDULED, $shipment->fresh()->status);

        // Store URL with the wrong secret is rejected too.
        $this->postJson('/webhooks/komerce/'.$store->id.'/platform-webhook-secret-123', $payload)
            ->assertStatus(401);

        $this->postJson('/webhooks/komerce/'.$store->id.'/store-webhook-secret-456', $payload)
            ->assertOk()
            ->assertExactJson(['received' => true]);
        $this->assertSame(Shipment::STATUS_SHIPPED, $shipment->fresh()->status);
        $this->assertSame('shipped', $order->fresh()->status);
    }

    public function test_komerce_webhook_platform_url_still_works_without_a_store_secret(): void
    {
        Queue::fake();
        [, , $store, $order] = $this->paidOrder('webhookfallback');
        $shipment = $this->bookedShipment($store, $order);

        $this->postJson('/webhooks/komerce/platform-webhook-secret-123', [
            'order_no' => 'KOMTESTORDER0001',
            'cnote' => 'KOMERKOMTESTAWB001',
            'status' => 'Dijemput',
        ])->assertOk();

        $this->assertSame(Shipment::STATUS_SHIPPED, $shipment->fresh()->status);
    }

    public function test_rajaongkir_lookups_use_the_store_api_key(): void
    {
        [, , $store] = $this->ownerStore('rates');
        $store->credentials()->create(['rajaongkir_api_key' => 'store-rajaongkir-key']);
        Http::fake([
            '*/destination/domestic-destination*' => Http::response(['data' => [[
                'id' => 40121,
                'label' => 'SUKAMAJU, CIBEUNYING KIDUL, BANDUNG',
            ]]]),
        ]);

        $destinations = app(ShippingQuoteService::class)->destinations('Sukamaju', $store);

        $this->assertSame(40121, $destinations[0]['id']);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('key', 'store-rajaongkir-key'));
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('key', 'platform-rajaongkir-key'));
    }

    public function test_active_store_dashboard_warns_about_platform_fallback_until_own_keys_are_saved(): void
    {
        [$user, $team, $store] = $this->ownerStore('dashboard', status: 'active');
        $store->update(['settings' => ['shipping' => [
            'origin_destination_id' => 31711,
            'origin_destination_name' => 'Gambir, Jakarta Pusat',
        ]]]);

        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('setupWarnings', fn ($warnings): bool => collect($warnings)
                    ->contains(fn (array $warning): bool => $warning['key'] === 'platform_credentials'
                        && str_contains($warning['message'], 'settle to the platform account'))));

        $this->storeMidtrans($store);
        $store->credentials()->first()->update([
            'rajaongkir_api_key' => 'store-rajaongkir-key',
            'komerce_api_key' => 'store-komerce-key-123',
        ]);

        $this->actingAs($user)
            ->get(route('teams.stores.dashboard', ['team' => $team, 'store' => $store]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('setupWarnings', fn ($warnings): bool => collect($warnings)
                    ->doesntContain(fn (array $warning): bool => $warning['key'] === 'platform_credentials')));
    }

    private function credentialsUrl(Team $team, Store $store, string $group): string
    {
        return route('teams.stores.credentials.update', ['team' => $team, 'store' => $store, 'group' => $group]);
    }

    /** @return array{0: User, 1: Team, 2: Store} */
    private function ownerStore(string $suffix, string $status = 'draft'): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create([
            'name' => 'Store '.$suffix,
            'slug' => 'store-'.$suffix.'-'.$team->id,
            'status' => $status,
        ]);

        return [$user, $team, $store];
    }

    private function storeMidtrans(Store $store, bool $production = false): StoreCredential
    {
        return $store->credentials()->create([
            'midtrans_server_key' => 'test-midtrans-server-store-key',
            'midtrans_client_key' => 'test-midtrans-client-store-key',
            'midtrans_signature_secret_key' => 'store-signature-secret',
            'midtrans_production' => $production,
        ]);
    }

    private function pendingOrder(Store $store, int $placedMinutesAgo = 0): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'order_number' => 'ORD-5-'.$store->id.'-'.uniqid(),
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer_name' => 'Andi Pratama',
            'customer_email' => 'andi@example.com',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jl. Sukamaju No. 2',
            'shipping_city' => 'Bandung',
            'shipping_province' => 'Jawa Barat',
            'shipping_postal_code' => '40121',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 15000,
            'discount_amount' => 0,
            'total' => 115000,
            'placed_at' => now()->subMinutes($placedMinutesAgo),
        ]);
    }

    private function pendingTransaction(Store $store, Order $order): PaymentTransaction
    {
        return $order->paymentTransactions()->create([
            'store_id' => $store->id,
            'gateway' => 'midtrans',
            'gateway_order_id' => 'MIDTRANS-5-'.$order->id,
            'amount' => 115000,
            'currency' => 'IDR',
            'status' => 'pending',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
        ]);
    }

    /** @return array<string, mixed> */
    private function notificationPayload(PaymentTransaction $transaction, string $secret): array
    {
        $payload = [
            'order_id' => $transaction->gateway_order_id,
            'transaction_id' => 'midtrans-notification-'.$transaction->id,
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '115000.00',
            'currency' => 'IDR',
            'payment_type' => 'bank_transfer',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$secret,
        );

        return $payload;
    }

    /** @return array{0: User, 1: Team, 2: Store, 3: Order} */
    private function paidOrder(string $suffix): array
    {
        [$user, $team, $store] = $this->ownerStore($suffix, status: 'active');
        $store->update(['settings' => ['shipping' => [
            'origin_destination_id' => 31711,
            'origin_destination_name' => 'Gambir, Jakarta Pusat',
            'pickup_name' => 'Gudang Nuvora',
            'pickup_phone' => '6281234567890',
            'pickup_address' => 'Jl. Merdeka No. 1, Gambir, Jakarta Pusat',
        ]]]);

        $customer = Customer::query()->create([
            'store_id' => $store->id, 'name' => 'Andi Pratama',
            'email' => 'andi-'.$suffix.'@example.com', 'password' => 'StrongPassword123!',
            'phone' => '081234567890',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id, 'name' => 'Linen Relaxed Blouse',
            'slug' => 'linen-relaxed-blouse-'.$suffix, 'status' => 'active',
            'price' => 329000, 'weight_grams' => 1000,
            'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 5,
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-5-'.$suffix,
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
            'shipping_destination_label' => 'SUKAMAJU, CIBEUNYING KIDUL, BANDUNG',
            'shipping_provider' => 'rajaongkir',
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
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
            'sku' => 'BLOUSE-'.$suffix,
            'price' => 329000,
            'is_active' => true,
        ]);
        $order->items()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Linen Relaxed Blouse',
            'variant_name' => 'Ivory / S',
            'sku' => 'BLOUSE-'.$suffix,
            'options' => [],
            'quantity' => 1,
            'track_inventory' => false,
            'unit_price' => 329000,
            'line_total' => 329000,
        ]);

        return [$user, $team, $store, $order];
    }

    private function bookedShipment(Store $store, Order $order): Shipment
    {
        $shipment = Shipment::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'status' => Shipment::STATUS_PICKUP_SCHEDULED,
            'courier' => 'jne',
            'service' => 'REG',
            'provider' => 'komerce',
            'provider_order_no' => 'KOMTESTORDER0001',
            'tracking_number' => 'KOMERKOMTESTAWB001',
            'booked_at' => now(),
            'pickup_scheduled_at' => now()->addHours(3),
        ]);
        $order->update(['shipping_tracking_number' => 'KOMERKOMTESTAWB001']);

        return $shipment;
    }

    private function fakeKomerce(): void
    {
        Http::fake([
            '*/tariff/api/v1/calculate*' => Http::response([
                'meta' => ['message' => 'Success Calculate Shipping', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'calculate_reguler' => [[
                        'shipping_name' => 'JNE', 'service_name' => 'REG23', 'weight' => 1,
                        'is_cod' => true, 'shipping_cost' => 18000, 'shipping_cashback' => 4500,
                        'shipping_cost_net' => 13500, 'grandtotal' => 347000, 'service_fee' => 0,
                        'net_income' => 329000, 'etd' => '2 day',
                    ]],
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
        ]);
    }
}
