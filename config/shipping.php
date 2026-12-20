<?php

use App\Services\Shipping\KomerceFulfillmentProvider;
use App\Services\Shipping\RajaOngkirShippingProvider;

return [
    'default' => env('SHIPPING_PROVIDER', 'rajaongkir'),
    'providers' => [
        'rajaongkir' => [
            'class' => RajaOngkirShippingProvider::class,
            'api_key' => env('RAJAONGKIR_API_KEY'),
            'base_url' => env('RAJAONGKIR_BASE_URL', 'https://rajaongkir.komerce.id/api/v1'),
            'couriers' => array_filter(explode(',', (string) env('RAJAONGKIR_COURIERS', 'jne,sicepat,jnt,pos,tiki'))),
        ],
    ],

    /*
     * Courier fulfillment (booking, pickup, label, tracking) through an
     * aggregator API, separate from rate quoting above. The Komerce driver
     * (stage 4b) is registered; without KOMERCE_API_KEY resolving it fails
     * friendly while the manual shipment flow keeps working. The base URL
     * defaults to the Komerce sandbox so a stray key can never book real
     * shipments or deduct a real balance.
     */
    'fulfillment' => [
        'default' => env('FULFILLMENT_PROVIDER', 'komerce'),
        'drivers' => [
            'komerce' => KomerceFulfillmentProvider::class,
        ],
        'providers' => [
            'komerce' => [
                'api_key' => env('KOMERCE_API_KEY'),
                'base_url' => env('KOMERCE_BASE_URL', 'https://api-sandbox.collaborator.komerce.id'),
                // Shared secret embedded in the webhook URL path
                // (/webhooks/komerce/{secret}); Komerce documents no
                // signature scheme, so this is our authenticity layer
                // alongside monotonic, idempotent transitions and the
                // polling reconciliation command (stage 4c).
                'webhook_secret' => env('KOMERCE_WEBHOOK_SECRET'),
            ],
        ],
    ],
];
