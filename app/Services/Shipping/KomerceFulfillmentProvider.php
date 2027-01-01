<?php

namespace App\Services\Shipping;

use App\Contracts\Shipping\FulfillmentProvider;
use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Models\Shipment;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Komerce Delivery Order API driver (stage 4b).
 *
 * Payloads and response shapes follow the official documentation read on
 * 2026-12-20:
 * - Base URL / endpoint list:
 *   https://www.rajaongkir.com/docs/delivery-order-api/getting_started/base-url
 * - Store Order: POST /order/api/v1/orders/store, returns
 *   data.order_id + data.order_no only (no AWB yet); BANK TRANSFER deducts
 *   the dashboard balance, insufficient balance rejects the order.
 *   https://www.rajaongkir.com/docs/delivery-order-api/Store_order/store_order
 * - Pickup Order: POST /order/api/v1/pickup/request, returns a list with
 *   per-order status and the issued AWB (data[].awb); pickup at least
 *   90 minutes ahead, Motor max 5 kg per order, Truk required from 10 kg.
 *   https://www.rajaongkir.com/docs/delivery-order-api/pickup_order
 * - Label Order: POST /order/api/v1/orders/print-label?page=&order_no=,
 *   returns data.path + data.base_64 (PDF).
 *   https://www.rajaongkir.com/docs/delivery-order-api/label_order
 * - Cancel Order: PUT /order/api/v1/orders/cancel {order_no}; Bank
 *   Transfer balance is refunded automatically.
 *   https://www.rajaongkir.com/docs/delivery-order-api/cancel_order
 * - History AWB: GET /order/api/v1/orders/history-airway-bill?shipping=&
 *   airway_bill=, returns data.last_status + data.history[].
 *   https://www.rajaongkir.com/docs/delivery-order-api/history_awb
 * - Calculate: GET /tariff/api/v1/calculate returns
 *   data.calculate_reguler/cargo/instant[] with shipping_name,
 *   service_name (route-dependent, e.g. REG23), shipping_cost and
 *   shipping_cashback.
 *   https://www.rajaongkir.com/docs/delivery-order-api/calculate
 *
 * Not verified against the live sandbox yet (stage 4d): the exact Calculate
 * request parameter names. The official page documents the response but
 * not the request fields, so this driver sends the field names the Store
 * Order documentation uses for the same concepts
 * (shipper_destination_id / receiver_destination_id) plus weight in
 * kilograms and item_value, and parses the response defensively. If the
 * sandbox rejects them, booking fails friendly and the manual flow stays
 * available; nothing is booked half-way.
 *
 * The base URL defaults to the sandbox in config, so a stray key cannot
 * book real shipments or deduct a real balance.
 */
class KomerceFulfillmentProvider implements FulfillmentProvider
{
    public const PROVIDER = 'komerce';

    /** @var list<string> */
    public const VEHICLES = ['Motor', 'Mobil', 'Truk'];

    /**
     * @param  array{api_key?: string|null, base_url?: string|null}  $credentials
     *                                                                             Per-store credentials resolved by StoreCredentialResolver (stage 5).
     *                                                                             Empty means the platform-wide config credentials, as before. The
     *                                                                             base URL stays platform-controlled so a merchant key can never be
     *                                                                             pointed at production by store settings alone.
     */
    public function __construct(private readonly array $credentials = []) {}

    public function bookShipment(Shipment $shipment, array $payload): array
    {
        // Idempotent per order: a shipment that already has a provider
        // order is never booked twice (no second balance deduction).
        if (filled($shipment->provider_order_no)) {
            return [
                'provider_order_no' => (string) $shipment->provider_order_no,
                'tracking_number' => $shipment->tracking_number,
                'provider_status' => $shipment->provider_status,
                'raw' => ['idempotent_replay' => true],
            ];
        }

        $service = $this->resolveService($payload);

        $items = (array) ($payload['items'] ?? []);
        $productTotal = (int) collect($items)->sum(fn (array $item): int => (int) $item['subtotal']);
        $shippingCost = (int) $service['shipping_cost'];

        $response = $this->request('POST', 'order/api/v1/orders/store', [
            'order_date' => Carbon::now()->format('Y-m-d H:i:s'),
            'brand_name' => (string) $payload['brand_name'],
            'shipper_name' => (string) $payload['shipper']['name'],
            'shipper_phone' => (string) $payload['shipper']['phone'],
            'shipper_destination_id' => (int) $payload['shipper']['destination_id'],
            'shipper_address' => (string) $payload['shipper']['address'],
            'shipper_email' => (string) $payload['shipper']['email'],
            'receiver_name' => (string) $payload['receiver']['name'],
            'receiver_phone' => (string) $payload['receiver']['phone'],
            'receiver_destination_id' => (int) $payload['receiver']['destination_id'],
            'receiver_address' => (string) $payload['receiver']['address'],
            'receiver_email' => (string) ($payload['receiver']['email'] ?? ''),
            'shipping' => (string) $payload['courier'],
            'shipping_type' => (string) $service['service_name'],
            // Orders reaching fulfillment are already paid through the
            // payment gateway; COD is out of scope for stage 4.
            'payment_method' => 'BANK TRANSFER',
            'shipping_cost' => $shippingCost,
            'shipping_cashback' => (int) ($service['shipping_cashback'] ?? 0),
            'service_fee' => 0,
            'additional_cost' => 0,
            'grand_total' => $productTotal + $shippingCost,
            'cod_value' => 0,
            'insurance_value' => 0,
            'notes' => (string) ($payload['notes'] ?? ''),
            'order_details' => $items,
        ]);

        $orderNo = (string) data_get($response, 'data.order_no', '');
        if ($orderNo === '') {
            throw new FulfillmentUnavailableException(
                'Komerce did not return an order number for this booking. Shipments can still be recorded manually.'
            );
        }

        return [
            'provider_order_no' => $orderNo,
            // The AWB is only issued by the pickup response.
            'tracking_number' => null,
            'provider_status' => null,
            'raw' => [
                'order_id' => data_get($response, 'data.order_id'),
                'shipping' => (string) $payload['courier'],
                'shipping_type' => (string) $service['service_name'],
                'shipping_cost' => $shippingCost,
                'shipping_cashback' => (int) ($service['shipping_cashback'] ?? 0),
                'message' => data_get($response, 'meta.message'),
            ],
        ];
    }

    public function requestPickup(Shipment $shipment, DateTimeInterface $pickupAt, string $vehicle): array
    {
        $pickupAt = Carbon::instance(\DateTime::createFromInterface($pickupAt));

        $response = $this->request('POST', 'order/api/v1/pickup/request', [
            'pickup_date' => $pickupAt->format('Y-m-d'),
            'pickup_time' => $pickupAt->format('H:i'),
            'pickup_vehicle' => $vehicle,
            'orders' => [
                ['order_no' => (string) $shipment->provider_order_no],
            ],
        ]);

        $entries = (array) data_get($response, 'data', []);
        $entry = collect($entries)->first(
            fn ($candidate): bool => is_array($candidate)
                && (string) ($candidate['order_no'] ?? '') === (string) $shipment->provider_order_no
        );

        if (! is_array($entry) || ($entry['status'] ?? null) !== 'success') {
            throw new FulfillmentUnavailableException(
                'Komerce could not schedule this pickup. The booking is kept; try another pickup time or record the shipment manually.'
            );
        }

        $awb = trim((string) ($entry['awb'] ?? ''));

        return [
            'pickup_scheduled_at' => $pickupAt,
            'tracking_number' => $awb !== '' ? $awb : null,
            'provider_status' => 'pickup_scheduled',
            'raw' => [
                'order_no' => $entry['order_no'] ?? null,
                'awb' => $awb !== '' ? $awb : null,
                'message' => data_get($response, 'meta.message'),
            ],
        ];
    }

    public function cancelShipment(Shipment $shipment): array
    {
        $response = $this->request('PUT', 'order/api/v1/orders/cancel', [
            'order_no' => (string) $shipment->provider_order_no,
        ]);

        return [
            'provider_status' => 'cancelled',
            'raw' => ['message' => data_get($response, 'meta.message')],
        ];
    }

    public function printLabel(Shipment $shipment, string $format = 'page_5'): array
    {
        $response = $this->request('POST', 'order/api/v1/orders/print-label', [], [
            'page' => $format,
            'order_no' => (string) $shipment->provider_order_no,
        ]);

        $base64 = (string) data_get($response, 'data.base_64', '');
        $path = (string) data_get($response, 'data.path', '');

        if ($base64 !== '') {
            $pdf = base64_decode($base64, true);
            if ($pdf === false || $pdf === '') {
                throw new FulfillmentUnavailableException(
                    'Komerce returned an unreadable label file. Try again or record the shipment manually.'
                );
            }

            // Private disk: the label is only served to the owning store's
            // merchant through an authorized download route.
            $labelPath = 'shipment-labels/'.$shipment->store_id.'/'.$shipment->id.'.pdf';
            Storage::disk('local')->put($labelPath, $pdf);

            return [
                'label_url' => $labelPath,
                'tracking_number' => $shipment->tracking_number,
                'raw' => ['path' => $path !== '' ? $path : null, 'stored' => true],
            ];
        }

        if ($path !== '') {
            // Docs: prepend /order before the returned /storage/... path.
            return [
                'label_url' => $this->baseUrl().'/order'.(str_starts_with($path, '/') ? $path : '/'.$path),
                'tracking_number' => $shipment->tracking_number,
                'raw' => ['path' => $path, 'stored' => false],
            ];
        }

        throw new FulfillmentUnavailableException(
            'Komerce did not return a label for this booking. Make sure pickup is scheduled first.'
        );
    }

    public function trackShipment(Shipment $shipment): array
    {
        $courier = app(KomerceCourierMap::class)->providerCourier($shipment->courier)
            ?? strtoupper($shipment->courier);

        $response = $this->request('GET', 'order/api/v1/orders/history-airway-bill', [], [
            'shipping' => $courier,
            'airway_bill' => (string) $shipment->tracking_number,
        ]);

        $history = (array) data_get($response, 'data.history', []);

        $events = [];
        foreach ($history as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $events[] = [
                'status' => (string) ($entry['status'] ?? $entry['code'] ?? 'update'),
                'description' => isset($entry['desc']) ? (string) $entry['desc'] : null,
                'occurred_at' => isset($entry['date'])
                    ? Carbon::parse((string) $entry['date'])
                    : null,
                'raw' => [
                    'code' => $entry['code'] ?? null,
                    'status' => $entry['status'] ?? null,
                    'desc' => $entry['desc'] ?? null,
                    'date' => $entry['date'] ?? null,
                    'last_status' => data_get($response, 'data.last_status'),
                ],
            ];
        }

        return $events;
    }

    /**
     * Resolve the exact Komerce service type for the courier/service the
     * customer picked at checkout, from the calculate response. Checkout
     * snapshots carry RajaOngkir service codes (REG, YES, EZ); Komerce
     * codes are route-dependent (REG23), so an exact match wins first,
     * then a prefix match (REG -> REG23), cheapest first. No match fails
     * friendly and the manual flow stays available.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resolveService(array $payload): array
    {
        $weightKg = max(0.1, ((int) $payload['weight_grams']) / 1000);

        $response = $this->request('GET', 'tariff/api/v1/calculate', [], [
            'shipper_destination_id' => (int) $payload['shipper']['destination_id'],
            'receiver_destination_id' => (int) $payload['receiver']['destination_id'],
            'weight' => $weightKg,
            'item_value' => (int) $payload['item_value'],
            'cod' => 'no',
        ]);

        $entries = collect(['calculate_reguler', 'calculate_cargo', 'calculate_instant'])
            ->flatMap(fn (string $group): array => (array) data_get($response, 'data.'.$group, []))
            ->filter(fn ($entry): bool => is_array($entry) && filled($entry['service_name'] ?? null))
            ->filter(fn (array $entry): bool => $this->normalizeCourierName((string) ($entry['shipping_name'] ?? ''))
                === $this->normalizeCourierName((string) $payload['courier']))
            ->values();

        $checkoutService = strtoupper(trim((string) ($payload['checkout_service'] ?? '')));

        $exact = $entries->filter(
            fn (array $entry): bool => strtoupper((string) $entry['service_name']) === $checkoutService
        );
        $prefix = $entries->filter(
            fn (array $entry): bool => $checkoutService !== ''
                && str_starts_with(strtoupper((string) $entry['service_name']), $checkoutService)
        );

        $match = ($exact->isNotEmpty() ? $exact : $prefix)
            ->sortBy(fn (array $entry): int => (int) ($entry['shipping_cost'] ?? PHP_INT_MAX))
            ->first();

        if (! is_array($match)) {
            throw new FulfillmentUnavailableException(
                'Komerce does not offer the courier service chosen at checkout for this route. Shipments can still be recorded manually.'
            );
        }

        return $match;
    }

    private function normalizeCourierName(string $name): string
    {
        // Calculate returns JNT where Store Order expects J&T.
        return str_replace(['&', ' '], '', strtoupper(trim($name)));
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->credentials['base_url'] ?? config('shipping.fulfillment.providers.komerce.base_url')), '/');
    }

    private function client(): PendingRequest
    {
        $key = (string) ($this->credentials['api_key'] ?? config('shipping.fulfillment.providers.komerce.api_key'));
        if ($key === '') {
            throw new FulfillmentUnavailableException(
                'The Komerce fulfillment API key is not configured for this store or the platform. Shipments can still be recorded manually.'
            );
        }

        return Http::baseUrl($this->baseUrl().'/')
            ->withHeaders(['x-api-key' => $key, 'Accept' => 'application/json'])
            ->timeout(20)
            ->connectTimeout(5);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $body = [], array $query = []): array
    {
        try {
            $pending = $this->client();
            if ($query !== []) {
                $pending = $pending->withQueryParameters($query);
            }
            $response = $pending->send($method, $path, $body === [] ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new FulfillmentUnavailableException(
                'Could not reach Komerce to complete this request. Nothing was booked; try again or record the shipment manually.'
            );
        }

        return $this->decode($response);
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $metaStatus = strtolower((string) data_get($json, 'meta.status', ''));
        $message = trim((string) data_get($json, 'meta.message', ''));

        if ($response->successful() && $metaStatus !== 'failed' && $metaStatus !== 'error') {
            return $json;
        }

        throw new FulfillmentUnavailableException($this->friendlyError($response->status(), $message));
    }

    private function friendlyError(int $status, string $providerMessage): string
    {
        if ($status === 401) {
            return 'Komerce rejected the API key. Check the Komerce credentials in store settings; shipments can still be recorded manually.';
        }

        $lower = strtolower($providerMessage);
        if (str_contains($lower, 'saldo') || str_contains($lower, 'balance') || str_contains($lower, 'insufficient')) {
            return 'The Komerce dashboard balance is not enough to book this shipment. Top up the balance or record the shipment manually.';
        }

        $detail = $providerMessage !== '' ? ' Komerce said: '.mb_substr($providerMessage, 0, 200) : '';

        return 'Komerce could not complete this request.'.$detail.' Shipments can still be recorded manually.';
    }
}
