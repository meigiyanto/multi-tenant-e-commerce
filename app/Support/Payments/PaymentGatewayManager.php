<?php

namespace App\Support\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Store;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class PaymentGatewayManager
{
    public function __construct(
        private readonly Container $container,
        private readonly StoreCredentialResolver $credentials,
    ) {}

    public function default(?Store $store = null): PaymentGateway
    {
        return $this->driver((string) config('payments.default'), store: $store);
    }

    /**
     * Resolve a gateway bound to the store's own credentials when the
     * merchant configured them, otherwise to the platform fallback
     * (stage 5). Without a store this behaves exactly as before.
     */
    public function driver(string $name, bool $requireEnabled = true, ?Store $store = null): PaymentGateway
    {
        $drivers = (array) config('payments.drivers', []);
        $class = $drivers[$name] ?? null;

        if (is_string($class) === false || ($requireEnabled && in_array($name, (array) config('payments.enabled', []), true) === false)) {
            throw new InvalidArgumentException("Payment gateway [{$name}] is not enabled.");
        }

        $parameters = [];
        if ($name === 'midtrans' && $store !== null) {
            $resolved = $this->credentials->midtrans($store);
            unset($resolved['source']);
            $parameters['credentials'] = $resolved;
        }

        $gateway = $this->container->make($class, $parameters);

        if ($gateway instanceof PaymentGateway === false) {
            throw new InvalidArgumentException("Payment gateway [{$name}] must implement PaymentGateway.");
        }

        return $gateway;
    }
}
