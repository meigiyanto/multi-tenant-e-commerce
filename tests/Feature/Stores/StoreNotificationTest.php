<?php

namespace Tests\Feature\Stores;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Stores\StoreEventNotification;
use App\Services\Notifications\StoreNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_adjustment_notifies_store_managers_when_available_stock_crosses_threshold(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $admin = User::factory()->create();
        $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);
        $product = $store->products()->create([
            'name' => 'Canvas Bag', 'slug' => 'canvas-bag', 'status' => 'active',
            'price' => 125000, 'track_inventory' => true,
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id, 'name' => 'Natural', 'sku' => 'BAG-NATURAL',
        ]);
        $variant->inventory()->create([
            'store_id' => $store->id, 'quantity' => 5, 'low_stock_threshold' => 3,
        ]);

        $this->actingAs($owner)->post(route('teams.stores.catalog.stock.adjust', [$team, $store, $product, $variant]), [
            'quantity' => -2,
            'notes' => 'Damaged stock',
        ])->assertRedirect();

        $notification = DatabaseNotification::query()
            ->where('notifiable_id', $owner->id)
            ->where('type', StoreEventNotification::class)
            ->where('data->event', 'inventory_low_stock')
            ->firstOrFail();

        $this->assertSame(3, data_get($notification->data, 'available_quantity'));
        $this->assertSame($store->id, data_get($notification->data, 'store_id'));
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'type' => StoreEventNotification::class,
            'data->event' => 'inventory_low_stock',
        ]);

        $this->actingAs($owner)->get(route('teams.stores.notifications.index', [$team, $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/notifications/index')
                ->where('unreadCount', 1)
                ->where('notifications.data.0.title', 'Low stock alert'));

        $this->actingAs($owner)->get(route('teams.stores.notifications.read', [$team, $store, $notification->id]))
            ->assertRedirect('/settings/teams/'.$team->slug.'/stores/'.$store->id.'/catalog/products/'.$product->id.'/edit');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_low_stock_alert_is_not_sent_when_threshold_is_disabled(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $product = $store->products()->create([
            'name' => 'Water Bottle', 'slug' => 'water-bottle', 'status' => 'active',
            'price' => 50000, 'track_inventory' => true,
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id, 'name' => 'Default', 'sku' => 'BOTTLE-01',
        ]);
        $variant->inventory()->create(['store_id' => $store->id, 'quantity' => 2]);

        $this->actingAs($owner)->post(route('teams.stores.catalog.stock.adjust', [$team, $store, $product, $variant]), [
            'quantity' => -1,
        ])->assertRedirect();

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $owner->id,
            'type' => StoreEventNotification::class,
        ]);
    }

    public function test_paid_order_notification_is_idempotent_and_scoped_to_store_owner(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'order_number' => 'ORD-STORE-NOTIFY-1',
            'status' => 'processing',
            'payment_status' => 'paid',
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '+628123456789',
            'shipping_address' => 'Test Street',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 100000,
            'placed_at' => now(),
        ]);

        $service = app(StoreNotificationService::class);
        $service->notifyOrderReady($order);
        $service->notifyOrderReady($order);

        foreach ([$owner, $admin] as $recipient) {
            $this->assertSame(1, DatabaseNotification::query()
                ->where('notifiable_id', $recipient->id)
                ->where('type', StoreEventNotification::class)
                ->where('data->event', 'order_ready')
                ->where('data->subject_id', $order->id)
                ->count());
        }

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $member->id,
            'type' => StoreEventNotification::class,
        ]);

        $this->actingAs($admin)->get(route('teams.stores.notifications.index', [$team, $store]))->assertOk();
        $this->actingAs($member)->get(route('teams.stores.notifications.index', [$team, $store]))->assertForbidden();
    }


    public function test_order_placement_and_payment_failure_notify_only_store_managers_once(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'order_number' => 'ORD-STORE-EVENTS-1',
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '+628123456789',
            'shipping_address' => 'Test Street',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 100000,
            'placed_at' => now(),
        ]);

        $service = app(StoreNotificationService::class);
        $service->notifyOrderPlaced($order);
        $service->notifyOrderPlaced($order);
        $service->notifyPaymentFailed($order, 'expired');
        $service->notifyPaymentFailed($order, 'expired');
        $service->notifyPaymentFailed($order, 'pending');

        foreach ([$owner, $admin] as $recipient) {
            foreach (['order_placed', 'payment_expired'] as $event) {
                $this->assertSame(1, DatabaseNotification::query()
                    ->where('notifiable_id', $recipient->id)
                    ->where('type', StoreEventNotification::class)
                    ->where('data->event', $event)
                    ->where('data->order_id', $order->id)
                    ->count());
            }
        }

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $member->id,
            'type' => StoreEventNotification::class,
        ]);
    }

    public function test_refund_request_and_status_notifications_are_sent_to_store_managers_once(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Refund Customer',
            'email' => 'refund-customer@example.com',
            'password' => 'password',
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-STORE-REFUND-1',
            'status' => 'processing',
            'payment_status' => 'paid',
            'customer_name' => 'Refund Customer',
            'customer_email' => 'refund-customer@example.com',
            'customer_phone' => '+628123456789',
            'shipping_address' => 'Test Street',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 100000,
            'placed_at' => now(),
        ]);
        $transaction = PaymentTransaction::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'gateway_order_id' => 'MID-REFUND-'.$order->id,
            'amount' => 100000,
            'currency' => 'IDR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        $refundRequest = RefundRequest::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'payment_transaction_id' => $transaction->id,
            'status' => 'requested',
            'reason' => 'The product arrived damaged.',
        ]);

        $service = app(StoreNotificationService::class);
        $service->notifyRefundRequested($refundRequest);
        $service->notifyRefundRequested($refundRequest);
        $refundRequest->update(['status' => 'under_review']);
        $service->notifyRefundStatusChanged($refundRequest, 'under_review');
        $service->notifyRefundStatusChanged($refundRequest, 'under_review');

        foreach ([$owner, $admin] as $recipient) {
            foreach (['refund_requested', 'refund_under_review'] as $event) {
                $this->assertSame(1, DatabaseNotification::query()
                    ->where('notifiable_id', $recipient->id)
                    ->where('type', StoreEventNotification::class)
                    ->where('data->event', $event)
                    ->where('data->refund_request_id', $refundRequest->id)
                    ->count());
            }
        }

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $member->id,
            'type' => StoreEventNotification::class,
        ]);
    }


    public function test_store_notification_inbox_and_read_actions_are_isolated_between_stores(): void
    {
        [$owner, $team, $store] = $this->ownedStore();
        $otherStore = $team->stores()->create([
            'name' => 'Other Notification Store',
            'slug' => 'other-notification-store-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $createOrder = static fn (Store $targetStore, string $number): Order => Order::query()->create([
            'store_id' => $targetStore->id,
            'order_number' => $number,
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '+628123456789',
            'shipping_address' => 'Test Street',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '12345',
            'currency' => 'IDR',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => 100000,
            'placed_at' => now(),
        ]);

        $service = app(StoreNotificationService::class);
        $service->notifyOrderPlaced($createOrder($store, 'ORD-STORE-ISOLATION-1'));
        $service->notifyOrderPlaced($createOrder($otherStore, 'ORD-STORE-ISOLATION-2'));

        $otherNotification = DatabaseNotification::query()
            ->where('notifiable_id', $owner->id)
            ->where('type', StoreEventNotification::class)
            ->where('data->store_id', $otherStore->id)
            ->firstOrFail();

        $this->actingAs($owner)
            ->get(route('teams.stores.notifications.index', [$team, $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unreadCount', 1)
                ->has('notifications.data', 1)
                ->where('notifications.data.0.message', 'Order ORD-STORE-ISOLATION-1 has been placed and is awaiting payment.'));

        $this->actingAs($owner)
            ->get(route('teams.stores.notifications.read', [$team, $store, $otherNotification->id]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('teams.stores.notifications.read-all', [$team, $store]))
            ->assertRedirect();

        $this->assertNotNull($otherNotification->fresh()->read_at);
        $this->assertSame(0, $owner->unreadNotifications()->where('data->store_id', $store->id)->count());
        $this->assertSame(1, $owner->unreadNotifications()->where('data->store_id', $otherStore->id)->count());
    }

    /** @return array{User, Team, Store} */
    private function ownedStore(): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create([
            'name' => 'Notification Store',
            'slug' => 'notification-store-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        return [$owner, $team, $store];
    }
}
