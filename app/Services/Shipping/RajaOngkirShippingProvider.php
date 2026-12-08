<?php

namespace App\Services\Shipping;

use App\Contracts\Shipping\ShippingProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * @phpstan-type CourierPayload array<string, mixed>
 * @phpstan-type ServicePayload array<string, mixed>
 * @phpstan-type NormalizedRate array{courier: string, courier_name: string, service: string, description: string, amount: int, etd: string}
 */
class RajaOngkirShippingProvider implements ShippingProvider
{
    private function client(): PendingRequest
    {
        $key = (string) config('shipping.providers.rajaongkir.api_key');
        if ($key === '') {
            throw new RuntimeException('The RajaOngkir API key is not configured.');
        }

        return Http::baseUrl(rtrim((string) config('shipping.providers.rajaongkir.base_url'), '/').'/')
            ->withHeaders(['key' => $key, 'Accept' => 'application/json'])
            ->timeout(20);
    }

    /** @return list<array<string, mixed>> */
    public function searchDestinations(string $query): array
    {
        $response = $this->client()->get('destination/domestic-destination', [
            'search' => $query,
            'limit' => 10,
            'offset' => 0,
        ]);

        if ($response->successful() === false) {
            throw new RuntimeException('Failed to retrieve shipping destinations from RajaOngkir.');
        }

        return $response->json('data', []);
    }

    /**
     * @param  list<string>  $couriers
     * @return list<array{courier: string, courier_name: string, service: string, description: string, amount: int, etd: string}>
     */
    public function calculate(int $originId, int $destinationId, int $weightGrams, array $couriers): array
    {
        $rates = [];

        foreach ($couriers as $courierCode) {
            $response = $this->client()->asForm()->post('calculate/domestic-cost', [
                'origin' => $originId,
                'destination' => $destinationId,
                'weight' => max(1, $weightGrams),
                'courier' => $courierCode,
                'price' => 'lowest',
            ]);

            if (in_array($response->status(), [400, 404, 422], true)) {
                continue;
            }

            if ($response->successful() === false) {
                throw new RuntimeException('Failed to calculate shipping rates from RajaOngkir.');
            }

            /** @var list<array<string, mixed>> $services */
            $services = (array) $response->json('data', []);
            foreach ($services as $service) {
                if (isset($service['costs'])) {
                    /** @var list<array<string, mixed>> $nestedServices */
                    $nestedServices = (array) $service['costs'];
                    foreach ($nestedServices as $nestedService) {
                        $rates[] = $this->normalizeRate($service, $nestedService);
                    }

                    continue;
                }

                $rates[] = [
                    'courier' => (string) ($service['code'] ?? $courierCode),
                    'courier_name' => (string) ($service['name'] ?? strtoupper((string) $courierCode)),
                    'service' => (string) ($service['service'] ?? ''),
                    'description' => (string) ($service['description'] ?? ''),
                    'amount' => (int) ($service['cost'] ?? 0),
                    'etd' => (string) ($service['etd'] ?? ''),
                ];
            }
        }

        return $rates;
    }

    /**
     * Retrieve AWB history from RajaOngkir. The API requires the recipient's
     * last five phone digits for courier verification.
     *
     * @return array<string, mixed>|null
     */
    public function track(string $airwayBill, string $courier, string $recipientPhone): ?array
    {
        $phoneDigits = preg_replace('/\D+/', '', $recipientPhone) ?? '';
        if (strlen($phoneDigits) < 5) {
            return null;
        }

        $query = http_build_query(['awb' => $airwayBill, 'courier' => $courier]);
        $response = $this->client()->asForm()->post('track/waybill?'.$query, [
            'last_phone_number' => substr($phoneDigits, -5),
        ]);

        if ($response->successful() === false || $response->json('meta.status') === 'error') {
            return null;
        }

        $data = $response->json('data');

        return is_array($data) ? $data : null;
    }

    /**
     * @param  CourierPayload  $courier
     * @param  ServicePayload  $service
     * @return NormalizedRate
     */
    private function normalizeRate(array $courier, array $service): array
    {
        $cost = $service['cost'] ?? [];
        if (is_array($cost) && array_is_list($cost)) {
            $cost = $cost[0] ?? [];
        }

        return [
            'courier' => (string) ($courier['code'] ?? ''),
            'courier_name' => (string) ($courier['name'] ?? strtoupper((string) ($courier['code'] ?? ''))),
            'service' => (string) ($service['service'] ?? ''),
            'description' => (string) ($service['description'] ?? ''),
            'amount' => (int) (is_array($cost) ? ($cost['value'] ?? 0) : $cost),
            'etd' => (string) (is_array($cost) ? ($cost['etd'] ?? '') : ($service['etd'] ?? '')),
        ];
    }
}