<?php

namespace Tests\Feature\Storefront;

use App\Exceptions\Payments\InvalidPaymentNotificationException;
use App\Services\Payments\PaymentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    public function test_midtrans_notification_returns_success_when_service_processes_payload(): void
    {
        $payload = [
            'order_id' => 'ORD-TEST-123',
            'transaction_id' => 'midtrans-transaction-123',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '105000.00',
            'signature_key' => 'test-signature',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans');

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true]);
    }

    public function test_midtrans_notification_returns_bad_request_when_service_rejects_payload(): void
    {
        $payload = [
            'order_id' => 'ORD-TEST-INVALID',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '105000.00',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans')
            ->andThrow(new RuntimeException('The payment notification signature is invalid.'));

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertBadRequest()
            ->assertExactJson([
                'success' => false,
                'message' => 'The payment notification signature is invalid.',
            ]);
    }

    public function test_midtrans_notification_passes_the_complete_payload_without_mutation(): void
    {
        $payload = [
            'order_id' => 'ORD-TEST-AMOUNT',
            'transaction_id' => 'midtrans-transaction-456',
            'transaction_status' => 'capture',
            'fraud_status' => 'accept',
            'status_code' => '200',
            'gross_amount' => '342000.00',
            'currency' => 'IDR',
            'signature_key' => 'another-test-signature',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans');

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true]);
    }

    public function test_midtrans_notification_acknowledges_invalid_signatures_without_triggering_retries(): void
    {
        $payload = [
            'order_id' => 'ORD-TEST-INVALID-SIGNATURE',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '105000.00',
            'signature_key' => 'invalid-signature',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans')
            ->andThrow(new InvalidPaymentNotificationException('The payment notification signature is invalid.'));

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true, 'ignored' => true]);
    }
    public function test_midtrans_test_notification_is_acknowledged_when_no_application_transaction_exists(): void
    {
        $payload = [
            'order_id' => 'payment_notif_test_MERCHANT_123',
            'transaction_id' => 'midtrans-test-transaction',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '105000.00',
            'signature_key' => 'valid-test-signature',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans')
            ->andThrow(new ModelNotFoundException());

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk()
            ->assertExactJson(['success' => true, 'ignored' => true]);
    }

    public function test_unknown_real_midtrans_order_still_returns_service_unavailable(): void
    {
        $payload = [
            'order_id' => 'ORD-REAL-ORDER-NOT-FOUND',
            'transaction_id' => 'midtrans-transaction',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '105000.00',
            'signature_key' => 'valid-signature',
        ];

        $payments = Mockery::mock(PaymentService::class);
        $payments->shouldReceive('handleNotification')
            ->once()
            ->with($payload, 'midtrans')
            ->andThrow(new ModelNotFoundException());

        $this->app->instance(PaymentService::class, $payments);

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertServiceUnavailable()
            ->assertJsonPath('success', false);
    }

}
