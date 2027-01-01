<?php

namespace App\Services\Shipping;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SIMULASI / DUMMY delivery chain for local demos.
 *
 * Walks one paid demo order through the full courier chain — booking
 * with a dummy AWB, pickup, in transit, out for delivery, and finally
 * delivered with proof of delivery (POD) — by POSTing example payloads
 * to the real Komerce webhook endpoint, so every status change goes
 * through KomerceWebhookController and ShipmentStatusSyncService
 * exactly like a provider event. Nothing here talks to a real courier
 * and no API key is needed; the shipment is labelled SIMULASI in its
 * provider order number, AWB, and notes.
 */
class DeliverySimulationService
{
    /** Webhook status per simulation step, in chain order. */
    public const STEPS = [
        'booking' => 'Diajukan',
        'pickup' => 'Dijemput',
        'transit' => 'Dikirim',
        'out_for_delivery' => 'Sedang Diantar',
        'delivered' => 'Selesai',
    ];

    public function ensureDemoOrder(bool $fresh = false): Order
    {
        return DB::transaction(function () use ($fresh): Order {
            $team = Team::query()->firstOrCreate(
                ['slug' => 'simulasi-pengiriman'],
                ['name' => 'SIMULASI Pengiriman', 'is_personal' => false],
            );
            $store = Store::query()->firstOrCreate(
                ['slug' => 'toko-simulasi'],
                ['team_id' => $team->id, 'name' => 'Toko SIMULASI', 'status' => 'active'],
            );
            if ($store->status !== 'active') {
                $store->update(['status' => 'active']);
            }
            // Storefront domain so the demo customer can open the
            // account pages and press "Pesanan diterima".
            $store->domains()->firstOrCreate(
                ['domain' => $store->slug.'.localhost'],
                [
                    'type' => 'subdomain',
                    'status' => 'active',
                    'is_primary' => true,
                    'verified_at' => now(),
                ],
            );
            $customer = Customer::query()->firstOrCreate(
                ['store_id' => $store->id, 'email' => 'customer.simulasi@example.test'],
                [
                    'name' => 'Andi Pratama (SIMULASI)',
                    'phone' => '081234567890',
                    'password' => 'DemoCustomer2026!',
                ],
            );

            if ($customer->email_verified_at === null) {
                $customer->forceFill(['email_verified_at' => now()])->save();
            }

            $order = $fresh ? null : Order::query()
                ->where('store_id', $store->id)
                ->where('order_number', 'like', 'SIM-%')
                ->latest('id')
                ->first();

            if ($order !== null && $order->status !== 'delivered') {
                return $order;
            }

            return Order::query()->create([
                'store_id' => $store->id,
                'customer_id' => $customer->id,
                'order_number' => 'SIM-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'status' => 'processing',
                'payment_status' => 'paid',
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_phone' => $customer->phone,
                'shipping_address' => 'Jl. Simulasi No. 1',
                'shipping_city' => 'Bandung',
                'shipping_province' => 'Jawa Barat',
                'shipping_postal_code' => '40121',
                'shipping_destination_id' => 40121,
                'shipping_provider' => 'simulasi',
                'shipping_courier' => 'jne',
                'shipping_service' => 'REG',
                'shipping_weight_grams' => 1000,
                'currency' => 'IDR',
                'subtotal' => 100000,
                'shipping_amount' => 10000,
                'discount_amount' => 0,
                'total' => 110000,
                'placed_at' => now(),
                'customer_note' => 'SIMULASI/DUMMY — bukan pesanan asli.',
            ]);
        });
    }

    /** Next step name for this order, or null when the chain is done. */
    public function nextStep(Order $order): ?string
    {
        $shipment = $this->simulationShipment($order);

        return match ($shipment?->status) {
            null => 'booking',
            Shipment::STATUS_BOOKED, Shipment::STATUS_PICKUP_SCHEDULED => 'pickup',
            Shipment::STATUS_SHIPPED => 'transit',
            Shipment::STATUS_IN_TRANSIT => 'out_for_delivery',
            Shipment::STATUS_OUT_FOR_DELIVERY => 'delivered',
            default => null,
        };
    }

    /**
     * Run one step through the real webhook endpoint.
     *
     * @return array{step: string, shipment: Shipment, order: Order}
     */
    public function runStep(Order $order, string $step): array
    {
        if (! array_key_exists($step, self::STEPS)) {
            throw new RuntimeException('Langkah simulasi tidak dikenal: '.$step);
        }

        $expected = $this->nextStep($order);
        if ($expected === null) {
            throw new RuntimeException('Rantai simulasi sudah selesai untuk pesanan ini. Pakai --fresh untuk pesanan baru.');
        }
        if ($step !== $expected) {
            throw new RuntimeException("Urutan tidak sah: langkah berikutnya adalah '{$expected}', bukan '{$step}'.");
        }

        $shipment = $step === 'booking'
            ? $this->bookDummyShipment($order)
            : $this->simulationShipment($order);

        $payload = [
            'order_no' => $shipment->provider_order_no,
            'cnote' => $shipment->tracking_number,
            'status' => self::STEPS[$step],
            'simulation' => true,
        ];

        if ($step === 'delivered') {
            // Proof of delivery: who received the parcel, when, and a
            // note. Without this the webhook path rejects the delivery.
            $payload += [
                'pod_receiver_name' => $order->customer_name,
                'pod_received_at' => now()->toDateTimeString(),
                'pod_note' => 'SIMULASI: diterima penerima, paket utuh.',
                'pod_photo_url' => 'simulasi/pod-contoh.jpg',
            ];
        }

        $this->postWebhook($payload);

        return [
            'step' => $step,
            'shipment' => $shipment->refresh(),
            'order' => $order->refresh(),
        ];
    }

    public function simulationShipment(Order $order): ?Shipment
    {
        return Shipment::query()
            ->where('store_id', $order->store_id)
            ->where('order_id', $order->id)
            ->where('provider_order_no', 'like', 'SIM-%')
            ->latest('id')
            ->first();
    }

    private function bookDummyShipment(Order $order): Shipment
    {
        $suffix = Str::upper(Str::random(8));

        return DB::transaction(function () use ($order, $suffix): Shipment {
            $shipment = Shipment::query()->create([
                'store_id' => $order->store_id,
                'order_id' => $order->id,
                'provider' => 'komerce',
                'provider_order_no' => 'SIM-'.$suffix,
                'courier' => 'jne',
                'service' => 'REG',
                'tracking_number' => 'SIMAWB'.$suffix,
                'status' => Shipment::STATUS_BOOKED,
                'provider_status' => 'Diajukan',
                'booked_at' => now(),
                'notes' => 'SIMULASI/DUMMY — booking dan AWB contoh, bukan kurir asli.',
            ]);
            $order->update([
                'shipping_tracking_number' => $shipment->tracking_number,
            ]);

            return $shipment;
        });
    }

    /** @param array<string, mixed> $payload */
    private function postWebhook(array $payload): void
    {
        $secret = (string) config('shipping.fulfillment.providers.komerce.webhook_secret');
        if ($secret === '') {
            // Local simulation only: a throwaway secret so the real
            // webhook route can be exercised without any real key.
            $secret = 'simulasi-lokal';
            config(['shipping.fulfillment.providers.komerce.webhook_secret' => $secret]);
        }

        $request = Request::create('/webhooks/komerce/'.$secret, 'POST', $payload);
        $request->headers->set('Accept', 'application/json');
        $response = app()->handle($request);

        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException(
                'Webhook simulasi ditolak (HTTP '.$response->getStatusCode().'). '
                .'Periksa KOMERCE_WEBHOOK_SECRET dan kredensial webhook toko.'
            );
        }
    }
}
