<?php

namespace App\Support\Shipping;

use App\Contracts\Shipping\FulfillmentProvider;
use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Models\Store;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves the configured fulfillment driver, mirroring
 * PaymentGatewayManager. A missing driver class or API key fails with a
 * friendly, merchant-safe message instead of a container error.
 */
class FulfillmentProviderManager
{
    public function __construct(
        private readonly Container $container,
        private readonly StoreCredentialResolver $credentials,
    ) {}

    /**
     * @throws FulfillmentUnavailableException
     */
    public function default(?Store $store = null): FulfillmentProvider
    {
        return $this->driver((string) config('shipping.fulfillment.default'), $store);
    }

    /**
     * @throws FulfillmentUnavailableException
     */
    public function driver(string $name, ?Store $store = null): FulfillmentProvider
    {
        $drivers = (array) config('shipping.fulfillment.drivers', []);

        if (array_key_exists($name, $drivers) === false) {
            throw new FulfillmentUnavailableException(
                "Fulfillment provider [{$name}] is not configured. Shipments can still be recorded manually."
            );
        }

        $class = $drivers[$name];

        if (is_string($class) === false || $class === '') {
            throw new FulfillmentUnavailableException(
                'Automatic courier booking is not available yet. Shipments can still be recorded manually.'
            );
        }

        // Stage 5: the store's own Komerce key wins; the platform key is
        // only the explicit fallback when the merchant has not set one.
        $credentials = $name === 'komerce' ? $this->credentials->komerce($store) : null;

        if (blank($credentials['api_key'] ?? config("shipping.fulfillment.providers.{$name}.api_key"))) {
            throw new FulfillmentUnavailableException(
                "The {$name} fulfillment API key is not configured for this store or the platform. Shipments can still be recorded manually."
            );
        }

        $driverCredentials = $credentials === null ? [] : [
            'api_key' => $credentials['api_key'],
            'base_url' => $credentials['base_url'],
        ];
        $provider = $this->container->make($class, $credentials === null ? [] : ['credentials' => $driverCredentials]);

        if ($provider instanceof FulfillmentProvider === false) {
            throw new FulfillmentUnavailableException(
                "Fulfillment provider [{$name}] must implement FulfillmentProvider."
            );
        }

        return $provider;
    }
}
