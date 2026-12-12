<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentHandoverService
{
    public function confirm(Store $store, Order $order, User $actor, array $data): Order
    {
        $method = $data['shipping_handover_method'];

        if ($method === 'simulation' && app()->environment('production')) {
            throw ValidationException::withMessages([
                'shipping_handover_method' => 'Simulated handover is disabled in production.',
            ]);
        }

        return DB::transaction(function () use ($store, $order, $actor, $data, $method): Order {
            $lockedOrder = Order::query()
                ->where('store_id', $store->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status !== 'paid' || $lockedOrder->status !== 'processing') {
                throw ValidationException::withMessages([
                    'shipping_handover_method' => 'Only paid orders awaiting shipment can be handed over.',
                ]);
            }

            if ($lockedOrder->preparation_status !== 'ready') {
                throw ValidationException::withMessages([
                    'shipping_handover_method' => 'Complete order preparation before confirming handover.',
                ]);
            }

            if (! filled($data['tracking_number'] ?? $lockedOrder->shipping_tracking_number)) {
                throw ValidationException::withMessages([
                    'tracking_number' => 'A tracking number or shipment reference is required before handover.',
                ]);
            }

            if ($lockedOrder->shipping_mode === 'simulation' && $method !== 'simulation') {
                throw ValidationException::withMessages([
                    'shipping_handover_method' => 'A simulated shipment reference cannot be handed to a real courier.',
                ]);
            }

            if ($method === 'simulation' && $lockedOrder->shipping_mode !== 'simulation') {
                throw ValidationException::withMessages([
                    'shipping_handover_method' => 'Simulated handover requires a simulated shipment booking.',
                ]);
            }

            $now = now();
            $fromStatus = $lockedOrder->status;
            $etaUpdates = [];
            if (preg_match('/(\d+)(?:\s*-\s*(\d+))?/', (string) $lockedOrder->shipping_etd, $matches) === 1) {
                $minimumDays = (int) $matches[1];
                $maximumDays = isset($matches[2]) ? (int) $matches[2] : $minimumDays;
                $etaUpdates['estimated_delivery_start_at'] = $now->copy()->addDays($minimumDays);
                $etaUpdates['estimated_delivery_end_at'] = $now->copy()->addDays(max($minimumDays, $maximumDays));
            }
            $lockedOrder->update([
                'status' => 'shipped',
                'shipping_tracking_number' => trim((string) ($data['tracking_number'] ?? $lockedOrder->shipping_tracking_number)),
                'shipping_tracking_url' => $data['tracking_url'] ?? $lockedOrder->shipping_tracking_url,
                'shipping_handover_method' => $method,
                'shipping_handover_recipient' => $data['shipping_handover_recipient'] ?? null,
                'shipping_handover_reference' => $data['shipping_handover_reference'] ?? null,
                'shipping_handover_notes' => $data['shipping_handover_notes'] ?? null,
                'shipping_handed_over_at' => $now,
                'shipped_at' => $now,
                ...$etaUpdates,
            ]);

            $lockedOrder->statusHistories()->create([
                'store_id' => $store->id,
                'user_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => 'shipped',
                'note' => $method === 'simulation'
                    ? 'Simulated courier handover recorded for development testing.'
                    : 'Package handover confirmed by the store. '.trim((string) ($data['shipping_handover_notes'] ?? '')),
            ]);

            return $lockedOrder->refresh();
        });
    }
}
