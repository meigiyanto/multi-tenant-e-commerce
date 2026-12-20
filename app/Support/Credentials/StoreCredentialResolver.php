<?php

namespace App\Support\Credentials;

use App\Models\Store;
use App\Models\StoreCredential;

/**
 * Resolves provider credentials for a store (stage 5).
 *
 * A credential group the merchant filled in themselves always wins.
 * Otherwise the platform-wide .env credentials are used as an explicit
 * fallback — convenient for demos and platform-operated stores, but it
 * means Midtrans settlement and the Komerce balance belong to the
 * platform account, not the merchant. The merchant UI and dashboard
 * warning state that plainly; nothing here ever returns a secret to a
 * frontend payload (see status()).
 *
 * Fallback is per group, never per field: a partial Midtrans group on
 * the store falls back to the whole platform group instead of mixing a
 * merchant server key with the platform signature secret.
 */
class StoreCredentialResolver
{
    public const SOURCE_STORE = 'store';

    public const SOURCE_PLATFORM = 'platform';

    public const SOURCE_NONE = 'none';

    /**
     * @return array{server_key: string|null, client_key: string|null, signature_secret_key: string|null, production: bool, source: string}
     */
    public function midtrans(?Store $store): array
    {
        $credentials = $this->credentialsFor($store);

        if ($credentials !== null && $credentials->hasMidtransCredentials()) {
            return [
                'server_key' => $credentials->midtrans_server_key,
                'client_key' => $credentials->midtrans_client_key,
                'signature_secret_key' => $credentials->midtrans_signature_secret_key,
                'production' => (bool) $credentials->midtrans_production,
                'source' => self::SOURCE_STORE,
            ];
        }

        $platform = [
            'server_key' => config('payments.gateways.midtrans.server_key'),
            'client_key' => config('payments.gateways.midtrans.client_key'),
            'signature_secret_key' => config('payments.gateways.midtrans.signature_secret_key'),
            'production' => (bool) config('payments.gateways.midtrans.production'),
        ];

        return $platform + [
            'source' => filled($platform['server_key']) ? self::SOURCE_PLATFORM : self::SOURCE_NONE,
        ];
    }

    /**
     * @return array{api_key: string|null, base_url: string, source: string}
     */
    public function rajaOngkir(?Store $store): array
    {
        $credentials = $this->credentialsFor($store);
        $baseUrl = (string) config('shipping.providers.rajaongkir.base_url');

        if ($credentials !== null && filled($credentials->rajaongkir_api_key)) {
            return [
                'api_key' => $credentials->rajaongkir_api_key,
                'base_url' => $baseUrl,
                'source' => self::SOURCE_STORE,
            ];
        }

        $platformKey = config('shipping.providers.rajaongkir.api_key');

        return [
            'api_key' => $platformKey,
            'base_url' => $baseUrl,
            'source' => filled($platformKey) ? self::SOURCE_PLATFORM : self::SOURCE_NONE,
        ];
    }

    /**
     * @return array{api_key: string|null, base_url: string, webhook_secret: string|null, source: string, webhook_secret_source: string}
     */
    public function komerce(?Store $store): array
    {
        $credentials = $this->credentialsFor($store);
        $baseUrl = (string) config('shipping.fulfillment.providers.komerce.base_url');

        $storeKey = $credentials !== null && filled($credentials->komerce_api_key)
            ? $credentials->komerce_api_key
            : null;
        $platformKey = config('shipping.fulfillment.providers.komerce.api_key');

        $storeSecret = $credentials !== null && filled($credentials->komerce_webhook_secret)
            ? $credentials->komerce_webhook_secret
            : null;
        $platformSecret = config('shipping.fulfillment.providers.komerce.webhook_secret');

        return [
            'api_key' => $storeKey ?? $platformKey,
            'base_url' => $baseUrl,
            'webhook_secret' => $storeSecret ?? $platformSecret,
            'source' => $storeKey !== null
                ? self::SOURCE_STORE
                : (filled($platformKey) ? self::SOURCE_PLATFORM : self::SOURCE_NONE),
            'webhook_secret_source' => $storeSecret !== null
                ? self::SOURCE_STORE
                : (filled($platformSecret) ? self::SOURCE_PLATFORM : self::SOURCE_NONE),
        ];
    }

    /**
     * Merchant-safe status for the settings UI and dashboard warnings.
     * Contains booleans and sources only — never a secret value, not even
     * masked fragments.
     *
     * @return array{
     *     midtrans: array{configured: bool, source: string, production: bool},
     *     rajaongkir: array{configured: bool, source: string},
     *     komerce: array{configured: bool, source: string, webhook_secret_configured: bool, webhook_secret_source: string}
     * }
     */
    public function status(Store $store): array
    {
        $midtrans = $this->midtrans($store);
        $rajaOngkir = $this->rajaOngkir($store);
        $komerce = $this->komerce($store);

        return [
            'midtrans' => [
                'configured' => filled($midtrans['server_key'])
                    && filled($midtrans['client_key'])
                    && filled($midtrans['signature_secret_key']),
                'source' => $midtrans['source'],
                'production' => $midtrans['production'],
            ],
            'rajaongkir' => [
                'configured' => filled($rajaOngkir['api_key']),
                'source' => $rajaOngkir['source'],
            ],
            'komerce' => [
                'configured' => filled($komerce['api_key']),
                'source' => $komerce['source'],
                'webhook_secret_configured' => filled($komerce['webhook_secret']),
                'webhook_secret_source' => $komerce['webhook_secret_source'],
            ],
        ];
    }

    private function credentialsFor(?Store $store): ?StoreCredential
    {
        if ($store === null) {
            return null;
        }

        // Reuse an already-loaded relation; otherwise one query per call.
        // Callers resolving several groups for one store (settings page,
        // dashboard) eager-load `credentials` first.
        return $store->relationLoaded('credentials')
            ? $store->credentials
            : $store->credentials()->first();
    }
}
