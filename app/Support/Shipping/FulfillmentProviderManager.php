<?php

namespace App\Support\Shipping;

use App\Contracts\Shipping\FulfillmentProvider;
use App\Exceptions\Shipping\FulfillmentUnavailableException;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves the configured fulfillment driver, mirroring
 * PaymentGatewayManager. In stage 4a no driver class is registered yet
 * (the Komerce driver arrives in stage 4b), so resolution fails with a
 * friendly, merchant-safe message instead of a container error.
 */
class FulfillmentProviderManager
{
    public function __construct(private readonly Container $container) {}

    /**
     * @throws FulfillmentUnavailableException
     */
    public function default(): FulfillmentProvider
    {
        return $this->driver((string) config('shipping.fulfillment.default'));
    }

    /**
     * @throws FulfillmentUnavailableException
     */
    public function driver(string $name): FulfillmentProvider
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

        if (blank(config("shipping.fulfillment.providers.{$name}.api_key"))) {
            throw new FulfillmentUnavailableException(
                "The {$name} fulfillment API key is not configured on the platform. Shipments can still be recorded manually."
            );
        }

        $provider = $this->container->make($class);

        if ($provider instanceof FulfillmentProvider === false) {
            throw new FulfillmentUnavailableException(
                "Fulfillment provider [{$name}] must implement FulfillmentProvider."
            );
        }

        return $provider;
    }
}
