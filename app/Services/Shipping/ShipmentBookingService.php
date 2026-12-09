<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ShipmentBookingService
{
    public function createSimulation(Store $store, Order $order): Order
    {
        if (app()->environment('production')) {
            throw ValidationException::withMessages([
                'shipment' => 'Simulated shipment booking is disabled in production.',
            ]);
        }

        return DB::transaction(function () use ($store, $order): Order {
            $lockedOrder = Order::query()
                ->where('store_id', $store->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status !== 'paid' || $lockedOrder->status !== 'processing') {
                throw ValidationException::withMessages([
                    'shipment' => 'Only paid orders in processing status can be booked.',
                ]);
            }

            if ($lockedOrder->preparation_status !== 'ready') {
                throw ValidationException::withMessages([
                    'shipment' => 'Complete order preparation before booking a shipment.',
                ]);
            }

            if ($lockedOrder->shipping_booking_status === 'booked') {
                throw ValidationException::withMessages([
                    'shipment' => 'A shipment has already been booked for this order.',
                ]);
            }

            if (! $lockedOrder->shipping_courier || ! $lockedOrder->shipping_service) {
                throw ValidationException::withMessages([
                    'shipment' => 'Courier and shipping service must be selected before booking.',
                ]);
            }

            $reference = 'SIM-'.strtoupper((string) $lockedOrder->shipping_courier).'-'.Str::upper(Str::random(12));
            $lockedOrder->update([
                'shipping_booking_status' => 'booked',
                'shipping_mode' => 'simulation',
                'shipping_booking_reference' => $reference,
                'shipping_tracking_number' => $reference,
                'shipping_tracking_url' => null,
                'shipping_booked_at' => now(),
            ]);

            return $lockedOrder->refresh();
        });
    }
}
