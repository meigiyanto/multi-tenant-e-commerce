<?php

namespace App\Services\Shipping;

/**
 * Manual-shipment helpers for the couriers offered at checkout.
 *
 * Tracking URLs point at each courier's official tracking page. None of
 * these couriers exposes a verified deep link that embeds the tracking
 * number, so the customer opens the official page and enters the number
 * shown next to the link; we deliberately do not invent query parameters.
 */
class CourierTracking
{
    /** @var array<string, array{label: string, tracking_url: string, pattern: string, hint: string}> */
    private const COURIERS = [
        'jne' => [
            'label' => 'JNE',
            'tracking_url' => 'https://www.jne.co.id/id/tracking/trace',
            'pattern' => '/^[A-Z0-9]{10,20}$/',
            'hint' => '10-20 letters or digits',
        ],
        'sicepat' => [
            'label' => 'SiCepat',
            'tracking_url' => 'https://www.sicepat.com/checkAwb',
            'pattern' => '/^[A-Z0-9]{10,16}$/',
            'hint' => '10-16 letters or digits (usually 12 digits)',
        ],
        'jnt' => [
            'label' => 'J&T Express',
            'tracking_url' => 'https://www.jet.co.id/track',
            'pattern' => '/^[A-Z0-9]{10,20}$/',
            'hint' => '10-20 letters or digits (usually starts with JP, JD, JX, or JZ)',
        ],
        'pos' => [
            'label' => 'Pos Indonesia',
            'tracking_url' => 'https://www.posindonesia.co.id/id/tracking',
            'pattern' => '/^[A-Z0-9]{11,20}$/',
            'hint' => '11-20 letters or digits',
        ],
        'tiki' => [
            'label' => 'TIKI',
            'tracking_url' => 'https://www.tiki.id/id/tracking',
            'pattern' => '/^[A-Z0-9]{10,20}$/',
            'hint' => '10-20 letters or digits (usually 12-16 digits)',
        ],
        'other' => [
            'label' => 'Other courier',
            'tracking_url' => '',
            'pattern' => '/^[A-Z0-9][A-Z0-9-]{4,39}$/',
            'hint' => '5-40 letters, digits, or hyphens',
        ],
    ];

    /** @return list<array{code: string, label: string}> */
    public function couriers(): array
    {
        $couriers = [];

        foreach (self::COURIERS as $code => $courier) {
            $couriers[] = ['code' => $code, 'label' => $courier['label']];
        }

        return $couriers;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys(self::COURIERS);
    }

    public function normalizeCourier(?string $courier): string
    {
        $code = strtolower(trim((string) $courier));

        return array_key_exists($code, self::COURIERS) ? $code : 'other';
    }

    public function normalizeTrackingNumber(string $trackingNumber): string
    {
        return strtoupper(str_replace([' ', "\t"], '', trim($trackingNumber)));
    }

    public function isValidTrackingNumber(string $courier, string $trackingNumber): bool
    {
        $pattern = self::COURIERS[$this->normalizeCourier($courier)]['pattern'];

        return preg_match($pattern, $this->normalizeTrackingNumber($trackingNumber)) === 1;
    }

    public function trackingNumberHint(string $courier): string
    {
        return self::COURIERS[$this->normalizeCourier($courier)]['hint'];
    }

    public function label(string $courier): string
    {
        return self::COURIERS[$this->normalizeCourier($courier)]['label'];
    }

    /**
     * Official courier tracking page for the given courier code, or null when
     * the courier is unknown / has no verified official tracking page.
     */
    public function trackingUrl(string $courier): ?string
    {
        $url = self::COURIERS[$this->normalizeCourier($courier)]['tracking_url'];

        return $url !== '' ? $url : null;
    }
}
