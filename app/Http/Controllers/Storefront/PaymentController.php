<?php

namespace App\Http\Controllers\Storefront;

use App\Exceptions\Payments\InvalidPaymentNotificationException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentService;
use App\Support\Stores\StoreContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function start(Request $request, string $storeSubdomain, string $orderNumber, StoreContext $context): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);

        $order = Order::query()
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->where('customer_id', $request->user('customer')->id)
            ->firstOrFail();

        $transaction = $this->payments->start($order);

        return redirect()->away($transaction->redirect_url);
    }

    public function notification(Request $request): JsonResponse
    {
        $context = [
            'order_id' => $request->input('order_id'),
            'transaction_id' => $request->input('transaction_id'),
            'transaction_status' => $request->input('transaction_status'),
            'payment_type' => $request->input('payment_type'),
            'status_code' => $request->input('status_code'),
            'gross_amount' => $request->input('gross_amount'),
        ];

        Log::info('Midtrans notification received', $context);

        try {
            $this->payments->handleNotification($request->all(), 'midtrans');
        } catch (InvalidPaymentNotificationException $exception) {
            Log::warning('Midtrans notification ignored because its signature is invalid', [
                ...$context,
                'exception' => $exception::class,
            ]);

            // Acknowledge permanently invalid notifications so Midtrans does not retry them.
            return response()->json(['success' => true, 'ignored' => true]);
        } catch (ModelNotFoundException $exception) {
            if (str_starts_with((string) ($context['order_id'] ?? ''), 'payment_notif_test_')) {
                Log::info('Midtrans test notification acknowledged without a matching application transaction', [
                    ...$context,
                    'exception' => $exception::class,
                ]);

                return response()->json(['success' => true, 'ignored' => true]);
            }

            Log::warning('Midtrans notification references an unknown payment transaction', [
                ...$context,
                'exception' => $exception::class,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Payment transaction not found. Midtrans may retry the notification.',
            ], 503);
        } catch (RuntimeException $exception) {
            Log::warning('Midtrans notification rejected', [
                ...$context,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => $exception->getMessage()], 400);
        } catch (Throwable $exception) {
            Log::error('Midtrans notification processing failed', [
                ...$context,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        Log::info('Midtrans notification processed', $context);

        return response()->json(['success' => true]);
    }
}
