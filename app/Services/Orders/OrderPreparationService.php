<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderPreparationService
{
    public const CHECKLIST_KEYS = [
        'items_verified',
        'stock_verified',
        'items_picked',
        'quality_checked',
        'packed',
        'label_prepared',
        'handover_ready',
    ];

    public function update(
        Store $store,
        Order $order,
        User $actor,
        array $data,
    ): Order {
        return DB::transaction(function () use ($store, $order, $actor, $data): Order {
            $lockedOrder = Order::query()
                ->where('store_id', $store->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->shipping_booking_status === 'booked') {
                throw ValidationException::withMessages([
                    'preparation_status' => 'Preparation cannot be changed after a shipment has been booked.',
                ]);
            }

            if ($lockedOrder->payment_status !== 'paid' || $lockedOrder->status !== 'processing') {
                throw ValidationException::withMessages([
                    'preparation_status' => 'Only paid orders that are still processing can be prepared.',
                ]);
            }

            $status = $data['preparation_status'];
            $checklist = collect(self::CHECKLIST_KEYS)
                ->mapWithKeys(fn (string $key): array => [$key => (bool) (($data['preparation_checklist'] ?? [])[$key] ?? false)])
                ->all();

            if ($status === 'ready' && in_array(false, $checklist, true)) {
                throw ValidationException::withMessages([
                    'preparation_checklist' => 'Complete every preparation checklist item before marking the order ready.',
                ]);
            }

            $now = now();
            $updates = [
                'preparation_status' => $status,
                'preparation_checklist' => $checklist,
                'package_weight_grams' => $data['package_weight_grams'] ?? null,
                'package_length_cm' => $data['package_length_cm'] ?? null,
                'package_width_cm' => $data['package_width_cm'] ?? null,
                'package_height_cm' => $data['package_height_cm'] ?? null,
                'package_count' => $data['package_count'],
                'preparation_notes' => $data['preparation_notes'] ?? null,
            ];

            if ($lockedOrder->preparation_started_at === null) {
                $updates['preparation_started_at'] = $now;
            }

            if ($status === 'ready') {
                $updates['preparation_ready_at'] = $now;
            } else {
                $updates['preparation_ready_at'] = null;
            }

            $lockedOrder->update($updates);

            return $lockedOrder->refresh();
        });
    }
}
