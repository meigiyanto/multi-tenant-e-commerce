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
    /**
     * @param  array{api_key?: string|null, base_url?: string|null}  $credentials
     *                                                                             Per-store credentials resolved by StoreCredentialResolver (stage 5).
     *                                                                             Empty means the platform-wide config credentials, as before.
     */
    public function __construct(private readonly array $credentials = []) {}

    private function client(): PendingRequest
    {
        $key = (string) ($this->credentials['api_key'] ?? config('shipping.providers.rajaongkir.api_key'));
        if ($key === '') {
            throw new RuntimeException('The RajaOngkir API key is not configured.');
        }

        return Http::baseUrl(rtrim((string) ($this->credentials['base_url'] ?? config('shipping.providers.rajaongkir.base_url')), '/').'/')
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
     * @return list<array<string, mixed>>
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
