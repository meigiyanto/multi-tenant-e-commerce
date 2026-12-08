<?php

namespace Tests\Unit\Shipping;

use App\Services\Shipping\RajaOngkirShippingProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RajaOngkirShippingProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'shipping.providers.rajaongkir.api_key' => 'demo-api-key',
            'shipping.providers.rajaongkir.base_url' => 'https://rajaongkir.komerce.id/api/v1',
        ]);
    }

    public function test_it_searches_domestic_destinations(): void
    {
        Http::fake([
            'rajaongkir.komerce.id/api/v1/destination/domestic-destination*' => Http::response([
                'data' => [['id' => 123, 'label' => 'Kebayoran Baru, Jakarta Selatan']],
            ]),
        ]);

        $destinations = app(RajaOngkirShippingProvider::class)->searchDestinations('Kebayoran');

        $this->assertSame(123, $destinations[0]['id']);
        Http::assertSent(fn ($request): bool => $request->hasHeader('key', 'demo-api-key')
            && str_contains($request->url(), 'search=Kebayoran'));
    }

    public function test_it_calculates_and_normalizes_shipping_services(): void
    {
        Http::fake([
            'rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
                'data' => [[
                    'code' => 'jne',
                    'name' => 'Jalur Nugraha Ekakurir',
                    'service' => 'REG',
                    'description' => 'Regular Service',
                    'cost' => 18000,
                    'etd' => '2-3',
                ]],
            ]),
        ]);

        $rates = app(RajaOngkirShippingProvider::class)->calculate(100, 200, 1500, ['jne', 'jnt']);

        $this->assertSame([
            'courier' => 'jne',
            'courier_name' => 'Jalur Nugraha Ekakurir',
            'service' => 'REG',
            'description' => 'Regular Service',
            'amount' => 18000,
            'etd' => '2-3',
        ], $rates[0]);
        Http::assertSent(fn ($request): bool => $request->hasHeader('key', 'demo-api-key')
            && $request['origin'] == 100
            && $request['destination'] == 200
            && $request['weight'] == 1500);
    }

    public function test_it_retrieves_airway_bill_tracking_history(): void
    {
        Http::fake([
            'rajaongkir.komerce.id/api/v1/track/waybill*' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [
                    'summary' => ['status' => 'In Transit'],
                    'manifest' => [[
                        'manifest_description' => 'Shipment received',
                        'manifest_date' => '2026-12-08',
                        'manifest_time' => '10:30:00',
                        'city_name' => 'Jakarta',
                    ]],
                ],
            ]),
        ]);

        $tracking = app(RajaOngkirShippingProvider::class)->track('JNE123456789', 'jne', '08123456789');

        $this->assertSame('In Transit', data_get($tracking, 'summary.status'));
        $this->assertSame('Shipment received', data_get($tracking, 'manifest.0.manifest_description'));
        Http::assertSent(fn ($request): bool => $request->hasHeader('key', 'demo-api-key')
            && str_contains($request->url(), 'awb=JNE123456789')
            && str_contains($request->url(), 'courier=jne')
            && $request['last_phone_number'] === '56789');
    }

    public function test_it_does_not_request_tracking_without_five_recipient_phone_digits(): void
    {
        Http::fake();

        $tracking = app(RajaOngkirShippingProvider::class)->track('JNE123456789', 'jne', '1234');

        $this->assertNull($tracking);
        Http::assertNothingSent();
    }
}