<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\ShipmentTrackingEvent;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentSimulationService
{
    private const EVENTS = [
        ['key' => 'courier_received', 'status' => 'received', 'description' => 'Paket diterima oleh ekspedisi (simulasi).'],
        ['key' => 'sorting', 'status' => 'sorting', 'description' => 'Paket sedang diproses dan disortir (simulasi).'],
        ['key' => 'destination_hub', 'status' => 'arrived_at_destination_hub', 'description' => 'Paket tiba di hub tujuan (simulasi).'],
        ['key' => 'out_for_delivery', 'status' => 'out_for_delivery', 'description' => 'Paket dibawa kurir untuk diantarkan ke customer (simulasi).'],
    ];

    public function advance(Store $store, Order $order, User $actor): ShipmentTrackingEvent
    {
        if (app()->environment('production')) {
            throw ValidationException::withMessages(['shipment' => 'Simulasi pengiriman tidak tersedia di production.']);
        }

        return DB::transaction(function () use ($store, $order, $actor): ShipmentTrackingEvent {
            $locked = Order::query()->where('store_id', $store->id)->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'shipped' || $locked->shipping_mode !== 'simulation' || $locked->shipping_handover_method !== 'simulation') {
                throw ValidationException::withMessages(['shipment' => 'Tahapan simulasi hanya tersedia untuk pesanan yang sudah diserahkan melalui simulasi.']);
            }

            $completed = ShipmentTrackingEvent::query()->where('order_id', $locked->id)->where('source', 'simulation')->count();
            if (! isset(self::EVENTS[$completed])) {
                throw ValidationException::withMessages(['shipment' => 'Seluruh tahapan ekspedisi simulasi sudah selesai.']);
            }

            $event = self::EVENTS[$completed];

            return ShipmentTrackingEvent::query()->create([
                'order_id' => $locked->id,
                'store_id' => $store->id,
                'actor_id' => $actor->id,
                'event_key' => $event['key'],
                'status' => $event['status'],
                'description' => $event['description'],
                'city' => null,
                'source' => 'simulation',
                'occurred_at' => now(),
            ]);
        });
    }

    public function confirmCustomerReceipt(Order $order): Order
    {
        if (app()->environment('production')) {
            throw ValidationException::withMessages(['delivery' => 'Konfirmasi simulasi tidak tersedia di production.']);
        }

        return DB::transaction(function () use ($order): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'shipped' || $locked->shipping_mode !== 'simulation' || $locked->shipping_handover_method !== 'simulation') {
                throw ValidationException::withMessages(['delivery' => 'Pesanan ini bukan pengiriman simulasi yang dapat dikonfirmasi.']);
            }

            $outForDelivery = ShipmentTrackingEvent::query()
                ->where('order_id', $locked->id)
                ->where('event_key', 'out_for_delivery')
                ->exists();

            if (! $outForDelivery) {
                throw ValidationException::withMessages(['delivery' => 'Customer hanya dapat mengonfirmasi setelah paket berstatus sedang diantarkan.']);
            }

            $now = now();
            $locked->update(['status' => 'delivered', 'delivered_at' => $now]);
            ShipmentTrackingEvent::query()->firstOrCreate(
                ['order_id' => $locked->id, 'event_key' => 'delivered'],
                [
                    'store_id' => $locked->store_id,
                    'actor_id' => null,
                    'status' => 'delivered',
                    'description' => 'Customer mengonfirmasi paket telah diterima (simulasi).',
                    'city' => null,
                    'source' => 'simulation',
                    'occurred_at' => $now,
                ],
            );
            $locked->statusHistories()->create([
                'store_id' => $locked->store_id,
                'user_id' => null,
                'from_status' => 'shipped',
                'to_status' => 'delivered',
                'note' => 'Customer confirmed receipt in shipment simulation.',
            ]);

            return $locked->refresh();
        });
    }

    public function nextStep(Order $order): ?array
    {
        $completed = ShipmentTrackingEvent::query()->where('order_id', $order->id)->where('source', 'simulation')->count();

        return self::EVENTS[$completed] ?? null;
    }
}
