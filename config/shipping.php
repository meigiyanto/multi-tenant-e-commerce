<?php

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
     * aggregator API, separate from rate quoting above. Stage 4a registers
     * the configuration only: the Komerce driver class arrives in stage 4b,
     * so the driver entry is null and resolving it fails friendly while the
     * manual shipment flow keeps working. The base URL defaults to the
     * Komerce sandbox so a stray key can never book real shipments.
     */
    'fulfillment' => [
        'default' => env('FULFILLMENT_PROVIDER', 'komerce'),
        'drivers' => [
            'komerce' => null,
        ],
        'providers' => [
            'komerce' => [
                'api_key' => env('KOMERCE_API_KEY'),
                'base_url' => env('KOMERCE_BASE_URL', 'https://api-sandbox.collaborator.komerce.id'),
            ],
        ],
    ],
];
