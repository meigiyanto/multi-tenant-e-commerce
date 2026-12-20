<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Exceptions\Payments\InvalidPaymentNotificationException;
use App\Exceptions\Payments\PaymentGatewayUnavailableException;
use App\Models\Inventory;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\RefundRequest;
use App\Notifications\Storefront\RefundRequestResult;
use App\Services\Notifications\OrderNotificationService;
use App\Services\Notifications\PlatformNotificationService;
use App\Services\Notifications\StoreNotificationService;
use App\Support\Payments\PaymentGatewayManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PaymentService
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    public function start(Order $order): PaymentTransaction
    {
        if ($order->payment_status !== 'pending' || $order->status !== 'pending') {
            throw new RuntimeException('This order cannot be paid.');
        }

        if ($order->currency !== 'IDR') {
            throw new RuntimeException('The Midtrans gateway only accepts IDR transactions.');
        }

        $gatewayName = (string) config('payments.default');
        $gateway = $this->gateways->driver($gatewayName, store: $order->store);
        $transaction = DB::transaction(function () use ($order, $gatewayName): PaymentTransaction {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status !== 'pending' || $lockedOrder->status !== 'pending') {
                throw new RuntimeException('This order cannot be paid.');
            }

            if ($lockedOrder->currency !== 'IDR') {
                throw new RuntimeException('The Midtrans gateway only accepts IDR transactions.');
            }

            $existing = $lockedOrder->paymentTransactions()
                ->where('gateway', $gatewayName)
                ->where('status', 'pending')
                ->whereNotNull('redirect_url')
                ->latest()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $inProgress = $lockedOrder->paymentTransactions()
                ->where('gateway', $gatewayName)
                ->where('status', 'pending')
                ->whereNull('redirect_url')
                ->exists();

            if ($inProgress) {
                throw new RuntimeException('A payment session is being created. Please try again in a few moments.');
            }

            $lockedOrder->update(['payment_status' => 'pending']);

            return $lockedOrder->paymentTransactions()->create([
                'store_id' => $lockedOrder->store_id,
                'gateway' => $gatewayName,
                'gateway_order_id' => $lockedOrder->order_number.'-'.Str::upper(Str::random(8)),
                'amount' => $lockedOrder->total,
                'currency' => $lockedOrder->currency,
                'status' => 'pending',
            ]);
        });

        if ($transaction->redirect_url !== null) {
            return $transaction;
        }

        try {
            $result = $gateway->createPayment($order, $transaction);
            $transaction->update([
                'token' => $result['token'],
                'redirect_url' => $result['redirect_url'],
                'metadata' => ['gateway_response' => $result['response']],
            ]);
        } catch (PaymentGatewayUnavailableException|ConnectionException $exception) {
            DB::transaction(function () use ($transaction, $exception): void {

                $lockedTransaction = PaymentTransaction::query()
                    ->whereKey($transaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $metadata = array_merge((array) ($lockedTransaction->metadata ?? []), [
                    'session_creation_uncertain' => [
                        'message' => $exception->getMessage(),
                        'occurred_at' => now()->toISOString(),
                    ],
                ]);

                $lockedTransaction->update(['metadata' => $metadata]);
            });

            throw $exception;
        } catch (Throwable $exception) {
            DB::transaction(function () use ($transaction, $exception): void {

                $lockedTransaction = PaymentTransaction::query()
                    ->whereKey($transaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $order = Order::query()
                    ->whereKey($lockedTransaction->order_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $inventoryError = $this->applyInventoryTransition($order, 'failed');

                $metadata = array_merge((array) ($lockedTransaction->metadata ?? []), [
                    'session_creation_error' => [
                        'message' => $exception->getMessage(),
                        'occurred_at' => now()->toISOString(),
                    ],
                ]);

                if ($inventoryError !== null) {
                    $metadata['inventory_review_required'] = $inventoryError;
                }

                $lockedTransaction->update(['status' => 'failed', 'metadata' => $metadata]);
                $order->update(['payment_status' => 'failed']);

                if ($order->status === 'pending') {
                    $order->update(['status' => 'cancelled']);
                    $order->statusHistories()->create([
                        'store_id' => $order->store_id,
                        'from_status' => 'pending',
                        'to_status' => 'cancelled',
                        'note' => 'Payment session creation failed; inventory reservation release attempted.',
                    ]);
                }

                if ($inventoryError !== null) {
                    Log::critical('Payment session failed and inventory requires manual review', [
                        'payment_transaction_id' => $lockedTransaction->id,
                        'order_id' => $order->order_number,
                        'reason' => $inventoryError,
                    ]);
                }
            });

            throw $exception;
        }

        return $transaction->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleNotification(array $payload, string $gatewayName): void
    {
        // Stage 5: the transaction identifies the owning store, and the
        // signature is verified with that store's own Midtrans secret
        // (platform fallback only when the merchant has not set one).
        // An unknown transaction keeps the previous behaviour: verify
        // against the platform credentials, then report not-found so
        // Midtrans retries instead of silently dropping the notification.
        $transaction = PaymentTransaction::query()
            ->where('gateway', $gatewayName)
            ->where('gateway_order_id', (string) ($payload['order_id'] ?? ''))
            ->first();

        $gateway = $this->gateways->driver($gatewayName, false, $transaction?->store);

        if ($gateway->verifyNotification($payload) === false) {
            throw new InvalidPaymentNotificationException('The payment notification signature is invalid.');
        }

        if ($transaction === null) {
            throw (new ModelNotFoundException)->setModel(PaymentTransaction::class);
        }

        if ($gatewayName === 'midtrans' && ($payload['transaction_status'] ?? null) === 'refund') {
            $this->applyVerifiedMidtransRefund($payload);

            return;
        }

        $this->assertValidStatusCode($payload);
        $this->applyVerifiedStatus($payload, $gateway, $gatewayName, true);
    }

    /**
     * A Midtrans refund notification is a refund event, not a payment-status
     * transition. Keep the original payment transaction marked as paid.
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyVerifiedMidtransRefund(array $payload): void
    {
        if ((string) ($payload['status_code'] ?? '') !== '200') {
            throw new RuntimeException('The Midtrans refund notification status code is invalid.');
        }

        $refundAmount = $this->normalizeAmount($payload['refund_amount'] ?? null);
        $refunds = $payload['refunds'] ?? null;

        if (! is_array($refunds) || $refunds === []) {
            throw new RuntimeException('The Midtrans refund notification does not contain refund details.');
        }

        $refundTotalCents = 0;
        $refundDetail = null;

        foreach ($refunds as $refund) {
            if (! is_array($refund) || ! isset($refund['refund_amount'])) {
                throw new RuntimeException('The Midtrans refund detail is invalid.');
            }

            $amount = $this->normalizeAmount($refund['refund_amount']);
            [$amountInteger, $amountFraction] = explode('.', $amount);
            $refundTotalCents += ((int) $amountInteger * 100) + (int) $amountFraction;

            if ($refundDetail === null || $amount === $refundAmount) {
                $refundDetail = $refund;
            }
        }

        [$refundInteger, $refundFraction] = explode('.', $refundAmount);
        $reportedRefundCents = ((int) $refundInteger * 100) + (int) $refundFraction;

        if ($refundTotalCents !== $reportedRefundCents) {
            throw new RuntimeException('The Midtrans refund details do not match the reported refund amount.');
        }

        $notificationReference = $refundDetail['refund_chargeback_id']
            ?? $refundDetail['refund_key']
            ?? null;

        if (blank($notificationReference)) {
            throw new RuntimeException('The Midtrans refund notification does not include a refund reference.');
        }

        $notification = [
            'order_id' => (string) ($payload['order_id'] ?? ''),
            'transaction_id' => (string) ($payload['transaction_id'] ?? ''),
            'transaction_status' => 'refund',
            'status_code' => '200',
            'gross_amount' => (string) ($payload['gross_amount'] ?? ''),
            'refund_amount' => $refundAmount,
            'payment_type' => $payload['payment_type'] ?? null,
            'refund_reference' => (string) $notificationReference,
            'refund_key' => $refundDetail['refund_key'] ?? null,
            'refund_method' => $refundDetail['refund_method'] ?? null,
            'refund_reason' => $refundDetail['reason'] ?? null,
            'bank_confirmed_at' => $refundDetail['bank_confirmed_at'] ?? null,
            'created_at' => $refundDetail['created_at'] ?? null,
        ];

        $notifiableRefundId = null;
        $alreadyResolved = false;

        DB::transaction(function () use ($payload, $refundAmount, $notification, &$notifiableRefundId, &$alreadyResolved): void {
            $transaction = PaymentTransaction::query()
                ->where('gateway', 'midtrans')
                ->where('gateway_order_id', (string) ($payload['order_id'] ?? ''))
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->status !== 'paid' || $transaction->paid_at === null) {
                throw new RuntimeException('Midtrans cannot confirm a refund for a payment that is not recorded as paid.');
            }

            if ($this->normalizeAmount($payload['gross_amount'] ?? null) !== $this->normalizeAmount($transaction->amount)) {
                throw new RuntimeException('The Midtrans refund gross amount does not match the original payment.');
            }

            if (isset($payload['currency']) && strtoupper((string) $payload['currency']) !== strtoupper($transaction->currency)) {
                throw new RuntimeException('The Midtrans refund currency does not match the original payment.');
            }

            $metadata = (array) ($transaction->metadata ?? []);
            $metadata['last_refund_notification'] = $notification;
            $transaction->update(['metadata' => $metadata]);

            $refundRequest = RefundRequest::query()
                ->where('payment_transaction_id', $transaction->id)
                ->whereIn('status', ['requested', 'under_review', 'processing', 'refunded'])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($refundRequest === null) {
                Log::critical('Midtrans confirmed a refund without a matching customer refund request', [
                    'payment_transaction_id' => $transaction->id,
                    'gateway_order_id' => $transaction->gateway_order_id,
                    'refund_reference' => $notification['refund_reference'],
                    'refund_amount' => $refundAmount,
                ]);

                return;
            }

            if ($refundRequest->status === 'refunded') {
                $alreadyResolved = true;

                return;
            }

            if ($refundAmount !== $this->normalizeAmount($transaction->amount)) {
                Log::critical('Midtrans confirmed a partial refund that the full-refund workflow cannot resolve automatically', [
                    'payment_transaction_id' => $transaction->id,
                    'refund_request_id' => $refundRequest->id,
                    'refund_amount' => $refundAmount,
                    'payment_amount' => (string) $transaction->amount,
                    'refund_reference' => $notification['refund_reference'],
                ]);

                return;
            }

            $refundRequest->update([
                'status' => 'refunded',
                'refund_reference' => (string) $notification['refund_reference'],
                'result_notes' => "Midtrans confirmed the refund.\n\n"
                    .'method: '.($notification['refund_method'] ?? 'not provided').";\n"
                    .'bank confirmation: '.($notification['bank_confirmed_at'] ?? 'not provided')
                    .'; reason: '.($notification['refund_reason'] ?? 'not provided').'.',
                'reviewed_at' => $refundRequest->reviewed_at ?? now(),
                'resolved_at' => now(),
            ]);

            $notifiableRefundId = $refundRequest->id;
        });

        if ($notifiableRefundId !== null) {
            $refundRequest = RefundRequest::query()->with(['customer', 'order'])->findOrFail($notifiableRefundId);
            $refundRequest->customer->notify(new RefundRequestResult($refundRequest));
            app(StoreNotificationService::class)->notifyRefundStatusChanged($refundRequest, 'refunded');
            app(PlatformNotificationService::class)->notifyAdmins([
                'event' => 'refund_completed',
                'title' => 'Refund completed',
                'message' => 'Midtrans confirmed the refund for order '.$refundRequest->order->order_number.'.',
                'url' => '/platform/admin/refunds',
                'subject_id' => $refundRequest->id,
            ]);
        }

        if ($alreadyResolved) {
            Log::info('Duplicate Midtrans refund notification acknowledged', [
                'order_id' => $payload['order_id'] ?? null,
                'refund_reference' => $notification['refund_reference'],
            ]);
        }
    }

    public function reconcilePendingTransactions(string $gatewayName = 'midtrans'): int
    {
        $reconciled = 0;
        /** @var array<int, PaymentGateway> $gatewaysByStore */
        $gatewaysByStore = [];

        PaymentTransaction::query()
            ->where('gateway', $gatewayName)
            ->where('status', 'pending')
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderBy('id')
            ->chunkById(50, function ($transactions) use ($gatewayName, &$reconciled, &$gatewaysByStore): void {
                foreach ($transactions as $transaction) {
                    try {
                        // Stage 5: status is fetched with the owning
                        // store's credentials (platform fallback only
                        // when the merchant has not set their own).
                        $gateway = $gatewaysByStore[$transaction->store_id]
                            ??= $this->gateways->driver($gatewayName, false, $transaction->store);
                        $payload = $gateway->getStatus($transaction->gateway_order_id);

                        if ($payload === null) {
                            $attempts = $this->recordReconciliationAttempt($transaction, 'not_found');
                            if ($transaction->redirect_url === null && $attempts >= 3) {
                                $this->failUnconfirmedSession($transaction);
                            }

                            continue;
                        }

                        if ((string) ($payload['order_id'] ?? '') !== $transaction->gateway_order_id) {
                            throw new RuntimeException('Order ID dari Midtrans GET Status tidak cocok.');
                        }

                        $this->assertValidStatusCode($payload);
                        $this->applyVerifiedStatus($payload, $gateway, $gatewayName, false);
                        $transaction->refresh();

                        $this->recordReconciliationAttempt($transaction, 'checked');

                        if (in_array($transaction->status, ['paid', 'failed', 'expired'], true)) {
                            $reconciled = $reconciled + 1;
                            Log::info('Midtrans payment reconciled from status API', [
                                'payment_transaction_id' => $transaction->id,
                                'order_id' => $transaction->gateway_order_id,
                                'status' => $transaction->status,
                            ]);
                        }
                    } catch (Throwable $exception) {
                        $this->recordReconciliationAttempt($transaction, 'error', $exception);
                        Log::warning('Midtrans payment reconciliation failed', [
                            'payment_transaction_id' => $transaction->id,
                            'order_id' => $transaction->gateway_order_id,
                            'exception' => $exception::class,
                            'message' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return $reconciled;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyVerifiedStatus(
        array $payload,
        PaymentGateway $gateway,
        string $gatewayName,
        bool $isNotification,
    ): void {
        $paidOrderId = null;
        $failedOrderId = null;
        $failedPaymentStatus = null;
        $notifyPlatformAdmins = false;

        DB::transaction(function () use ($payload, $gateway, $gatewayName, $isNotification, &$paidOrderId, &$failedOrderId, &$failedPaymentStatus, &$notifyPlatformAdmins): void {
            $transaction = PaymentTransaction::query()
                ->where('gateway', $gatewayName)
                ->where('gateway_order_id', $payload['order_id'] ?? '')
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->normalizeAmount($payload['gross_amount'] ?? null) !== $this->normalizeAmount($transaction->amount)) {
                throw new RuntimeException('The payment notification amount does not match the transaction.');
            }

            if ($isNotification === false && isset($payload['currency']) === false) {
                throw new RuntimeException('The Midtrans status response does not include a currency.');
            }

            if (isset($payload['currency']) && strtoupper((string) $payload['currency']) !== strtoupper($transaction->currency)) {
                throw new RuntimeException('The payment notification currency does not match the transaction.');
            }

            $status = $gateway->normalizeStatus($payload);

            if (in_array($transaction->status, ['paid', 'failed', 'expired'], true)) {
                if ($transaction->status === 'paid' && $status === 'paid') {
                    $paidOrderId = $transaction->order_id;
                }

                return;
            }

            $order = Order::query()->whereKey($transaction->order_id)->lockForUpdate()->firstOrFail();

            if ($order->payment_status === 'paid' && $status !== 'paid') {
                throw new RuntimeException('The order status does not allow this payment update.');
            }

            $inventoryError = null;

            if ($order->status === 'cancelled') {
                if ($status === 'paid') {
                    $inventoryError = 'Payment was received after the order was cancelled; manual review is required.';
                }
            } elseif ($order->status !== 'pending') {
                $inventoryError = 'The order status does not allow an automatic payment transition; manual review is required.';
            } else {
                $inventoryError = $this->applyInventoryTransition($order, $status);
            }

            $metadata = array_merge((array) ($transaction->metadata ?? []), [
                $isNotification ? 'last_notification' : 'last_status_response' => $this->safeNotificationMetadata($payload),
            ]);

            if ($inventoryError !== null) {
                $metadata['inventory_review_required'] = $inventoryError;
            }

            $transaction->update([
                'status' => $status,
                'gateway_transaction_id' => $payload['transaction_id'] ?? $transaction->gateway_transaction_id,
                'metadata' => $metadata,
                'paid_at' => $status === 'paid' ? now() : null,
            ]);

            $order->update(['payment_status' => $status]);

            if ($status === 'paid') {
                $paidOrderId = $order->id;
                $notifyPlatformAdmins = true;
            } elseif (in_array($status, ['failed', 'expired'], true)) {
                $failedOrderId = $order->id;
                $failedPaymentStatus = $status;
            }

            if ($status === 'paid' && $order->status === 'pending' && $inventoryError === null) {
                $order->update(['status' => 'processing']);
                $order->statusHistories()->create([
                    'store_id' => $order->store_id,
                    'from_status' => 'pending',
                    'to_status' => 'processing',
                    'note' => 'Payment confirmed by '.$gatewayName.'.',
                ]);
            } elseif (in_array($status, ['failed', 'expired'], true) && $order->status === 'pending') {
                $order->update(['status' => 'cancelled']);
                $order->statusHistories()->create([
                    'store_id' => $order->store_id,
                    'from_status' => 'pending',
                    'to_status' => 'cancelled',
                    'note' => 'Payment '.$status.'; inventory reservation released.',
                ]);
            }

            if ($inventoryError !== null) {
                Log::critical('Payment confirmed but inventory/order requires manual review', [
                    'payment_transaction_id' => $transaction->id,
                    'order_id' => $transaction->gateway_order_id,
                    'order_status' => $order->status,
                    'payment_status' => $status,
                    'reason' => $inventoryError,
                ]);
            }
        });

        if ($failedOrderId !== null && $failedPaymentStatus !== null) {
            $failedOrder = Order::query()->with('store.team')->find($failedOrderId);
            if ($failedOrder !== null) {
                app(StoreNotificationService::class)->notifyPaymentFailed($failedOrder, $failedPaymentStatus);
            }
        }

        if ($paidOrderId !== null) {
            app(OrderNotificationService::class)->queuePaymentConfirmed($paidOrderId);
            $paidOrder = Order::query()->with('store.team')->find($paidOrderId);
            if ($paidOrder !== null && $paidOrder->status === 'processing') {
                app(StoreNotificationService::class)->notifyOrderReady($paidOrder);
            }

            if ($notifyPlatformAdmins) {
                if ($paidOrder !== null) {
                    app(PlatformNotificationService::class)->notifyAdmins([
                        'event' => 'payment_confirmed', 'title' => 'Payment confirmed',
                        'message' => 'Payment for order '.$paidOrder->order_number.' was confirmed.',
                        'url' => '/platform/admin/notifications', 'subject_id' => $paidOrder->id,
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertValidStatusCode(array $payload): void
    {
        $statusCode = $payload['status_code'] ?? null;

        if (
            (is_string($statusCode) === false && is_int($statusCode) === false)
            || preg_match('/^\\d{3}$/', (string) $statusCode) !== 1
        ) {
            throw new RuntimeException('The Midtrans status code is invalid.');
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');

        if (in_array($transactionStatus, ['settlement', 'capture'], true) && (string) $statusCode !== '200') {
            throw new RuntimeException('Successful Midtrans transactions must use status code 200.');
        }
    }

    private function recordReconciliationAttempt(
        PaymentTransaction $transaction,
        string $result,
        ?Throwable $exception = null,
    ): int {
        return DB::transaction(function () use ($transaction, $result, $exception): int {
            $locked = PaymentTransaction::query()->whereKey($transaction->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== 'pending') {
                return 0;
            }

            $metadata = (array) ($locked->metadata ?? []);
            $attempts = $result === 'not_found' ? (int) data_get($metadata, 'reconciliation.not_found_attempts', 0) + 1 : 0;
            $metadata['reconciliation'] = [
                'checked_at' => now()->toISOString(),
                'result' => $result,
                'not_found_attempts' => $attempts,
                'error' => $exception?->getMessage(),
            ];

            $locked->update(['metadata' => $metadata]);

            return $attempts;
        });
    }

    private function failUnconfirmedSession(PaymentTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            $lockedTransaction = PaymentTransaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (
                $lockedTransaction === null
                || $lockedTransaction->status !== 'pending'
                || $lockedTransaction->redirect_url !== null
                || (int) data_get($lockedTransaction->metadata, 'reconciliation.not_found_attempts', 0) < 3
            ) {
                return;
            }

            $order = Order::query()
                ->whereKey($lockedTransaction->order_id)
                ->lockForUpdate()
                ->firstOrFail();
            $inventoryError = $this->applyInventoryTransition($order, 'failed');
            $metadata = (array) ($lockedTransaction->metadata ?? []);
            $metadata['session_creation_unconfirmed_at'] = now()->toISOString();

            if ($inventoryError !== null) {
                $metadata['inventory_review_required'] = $inventoryError;
            }

            $lockedTransaction->update(['status' => 'failed', 'metadata' => $metadata]);
            $order->update(['payment_status' => 'failed']);

            if ($order->status === 'pending') {
                $order->update(['status' => 'cancelled']);
                $order->statusHistories()->create([
                    'store_id' => $order->store_id,
                    'from_status' => 'pending',
                    'to_status' => 'cancelled',
                    'note' => 'Midtrans session was not found after repeated status checks; inventory release attempted.',
                ]);
            }

            if ($inventoryError !== null) {
                Log::critical('Unconfirmed payment session requires inventory review', [
                    'payment_transaction_id' => $lockedTransaction->id,
                    'order_id' => $order->order_number,
                    'reason' => $inventoryError,
                ]);
            }
        });
    }

    private function normalizeAmount(mixed $amount): string
    {
        if (is_string($amount) === false && is_int($amount) === false && is_float($amount) === false) {
            throw new RuntimeException('The payment notification amount is invalid.');
        }

        $amount = (string) $amount;
        if (preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $amount) === 0) {
            throw new RuntimeException('The payment notification amount is invalid.');
        }

        [$integer, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';

        return $integer.'.'.str_pad($fraction, 2, '0');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, scalar|null>
     */
    private function safeNotificationMetadata(array $payload): array
    {
        $allowed = [
            'order_id', 'transaction_id', 'transaction_status', 'fraud_status',
            'status_code', 'gross_amount', 'currency', 'payment_type',
            'transaction_time', 'settlement_time', 'bank', 'card_type',
        ];

        return array_filter(
            array_intersect_key($payload, array_flip($allowed)),
            static fn (mixed $value): bool => is_scalar($value) || $value === null,
        );
    }

    private function applyInventoryTransition(Order $order, string $status): ?string
    {
        if (in_array($status, ['paid', 'failed', 'expired'], true) === false) {
            return null;
        }

        $expected = $order->items()
            ->where('track_inventory', true)
            ->whereNotNull('product_variant_id')
            ->get()
            ->groupBy('product_variant_id')
            ->map(fn ($items): int => (int) $items->sum('quantity'));

        if ($expected->isEmpty()) {
            return null;
        }

        $reservations = InventoryReservation::query()
            ->where('store_id', $order->store_id)
            ->where('order_id', $order->id)
            ->where('status', 'reserved')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_variant_id');

        if ($reservations->count() !== $expected->count()) {
            return 'The inventory reservation ledger is incomplete for this order.';
        }

        $transitions = [];
        foreach ($expected as $variantId => $quantity) {
            $reservation = $reservations->get($variantId);
            if ($reservation === null || $reservation->quantity !== $quantity) {
                return 'The inventory reservation quantity does not match the order items.';
            }

            $inventory = Inventory::query()
                ->where('store_id', $order->store_id)
                ->whereKey($reservation->inventory_id)
                ->where('product_variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            if ($inventory === null || $inventory->reserved_quantity < $quantity) {
                return 'The inventory reservation is missing or inconsistent for this order.';
            }

            if ($status === 'paid' && $inventory->quantity < $quantity) {
                return 'Insufficient inventory to complete the payment.';
            }

            $transitions[] = [$reservation, $inventory, $quantity];
        }

        foreach ($transitions as [$reservation, $inventory, $quantity]) {
            if ($status === 'paid') {
                $balanceAfter = (int) $inventory->quantity - $quantity;
                $inventory->decrement('quantity', $quantity);
                $reservation->update(['status' => 'consumed', 'consumed_at' => now()]);
                $inventory->movements()->create([
                    'store_id' => $order->store_id,
                    'user_id' => null,
                    'type' => 'sale',
                    'quantity' => -$quantity,
                    'balance_after' => $balanceAfter,
                    'reference' => $order->order_number,
                    'notes' => 'Stock deducted for paid order '.$order->order_number.'.',
                ]);
            } else {
                $reservation->update(['status' => 'released', 'released_at' => now()]);
            }

            $inventory->decrement('reserved_quantity', $quantity);
        }

        return null;
    }
}
