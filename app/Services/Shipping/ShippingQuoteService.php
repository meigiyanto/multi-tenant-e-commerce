<?php

namespace App\Services\Shipping;

use App\Contracts\Shipping\ShippingProvider;
use App\Models\Cart;
use App\Models\Store;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class ShippingQuoteService
{
    public function __construct(
        private readonly ShippingProvider $provider,
        private readonly StoreCredentialResolver $credentials,
    ) {}

    /**
     * The rate provider bound to the store's own RajaOngkir key when the
     * merchant configured one (stage 5); otherwise the injected provider
     * with platform credentials, exactly as before. A non-RajaOngkir
     * provider (including test doubles) is always used as injected.
     */
    private function providerFor(?Store $store): ShippingProvider
    {
        if ($store !== null && $this->provider instanceof RajaOngkirShippingProvider) {
            $resolved = $this->credentials->rajaOngkir($store);
            if ($resolved['source'] === StoreCredentialResolver::SOURCE_STORE) {
                return new RajaOngkirShippingProvider([
                    'api_key' => $resolved['api_key'],
                    'base_url' => $resolved['base_url'],
                ]);
            }
        }

        return $this->provider;
    }

    /** @return list<array<string, mixed>> */
    public function destinations(string $query, ?Store $store = null): array
    {
        return $this->providerFor($store)->searchDestinations($query);
    }

    public function weight(Cart $cart): int
    {
        $cart->loadMissing('items.product');
        // Chargeable weight: max(actual, volumetric) per product, so bulky
        // light parcels are quoted the way couriers bill them.
        $weight = $cart->items->sum(fn ($item): int => $item->product->chargeableWeightGrams() * (int) $item->quantity);

        return max(1, (int) $weight);
    }

    /**
     * Resolve a destination ID to the provider's canonical record so labels
     * stored on addresses/orders come from the provider, not from a
     * client-supplied string. The label hint is only used as the search
     * query; the returned record must match the requested ID.
     *
     * @return array{id: int, label: string, city_name: string, province_name: string, zip_code: string}
     */
    public function verifiedDestination(int $destinationId, ?string $labelHint, ?Store $store = null): array
    {
        $query = trim((string) $labelHint);
        if (mb_strlen($query) < 3) {
            throw ValidationException::withMessages(['shipping_destination_id' => 'Please select a shipping destination from the search results.']);
        }

        try {
            $results = $this->providerFor($store)->searchDestinations($query);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['shipping_destination_id' => $exception->getMessage()]);
        }

        foreach ($results as $result) {
            if ((int) ($result['id'] ?? 0) === $destinationId) {
                return [
                    'id' => $destinationId,
                    'label' => (string) ($result['label'] ?? $result['text'] ?? $query),
                    'city_name' => (string) ($result['city_name'] ?? $result['city'] ?? ''),
                    'province_name' => (string) ($result['province_name'] ?? $result['province'] ?? ''),
                    'zip_code' => (string) ($result['zip_code'] ?? ''),
                ];
            }
        }

        throw ValidationException::withMessages(['shipping_destination_id' => 'The selected shipping destination could not be verified. Please search and select it again.']);
    }

    /** @return list<array{courier: string, courier_name: string, service: string, description: string, amount: int, etd: string}> */
    public function rates(Store $store, Cart $cart, int $destinationId): array
    {
        $settings = $store->settings ?? [];
        $originId = (int) data_get($settings, 'shipping.origin_destination_id', 0);

        if ($originId < 1) {
            throw ValidationException::withMessages(['shipping' => 'The store owner has not configured the shipping origin address.']);
        }

        $weight = $this->weight($cart);
        $couriers = array_values(array_filter((array) config('shipping.providers.rajaongkir.couriers', []), 'is_string'));
        /** @var list<string> $couriers */
        $credentialSource = $this->credentials->rajaOngkir($store)['source'];
        $cacheKey = 'shipping-rates:'.hash('sha256', implode('|', [$store->id, $credentialSource, $originId, $destinationId, $weight, implode(',', $couriers)]));

        /** @var list<array{courier: string, courier_name: string, service: string, description: string, amount: int, etd: string}> $rates */
        $rates = Cache::remember($cacheKey, now()->addSeconds(90), fn (): array => $this->providerFor($store)->calculate($originId, $destinationId, $weight, $couriers));

        usort($rates, static function (array $first, array $second): int {
            $providerOrder = strcasecmp($first['courier_name'], $second['courier_name']);

            if ($providerOrder !== 0) {
                return $providerOrder;
            }

            $priceOrder = (int) $first['amount'] <=> (int) $second['amount'];

            return $priceOrder !== 0 ? $priceOrder : strcasecmp($first['service'], $second['service']);
        });

        return $rates;
    }

    /** @return array{courier: string, courier_name: string, service: string, description: string, amount: int, etd: string} */
    public function selectedRate(Store $store, Cart $cart, int $destinationId, string $courier, string $service): array
    {
        $rate = collect($this->rates($store, $cart, $destinationId))->first(
            fn (array $item): bool => $item['courier'] === $courier && $item['service'] === $service,
        );

        if ($rate === null) {
            throw ValidationException::withMessages(['shipping_service' => 'The selected shipping service is invalid or the rate has changed. Please recalculate shipping.']);
        }

        return $rate;
    }
}
