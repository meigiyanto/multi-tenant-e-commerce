<?php

namespace App\Services\Shipping;

/**
 * Maps checkout courier codes to Komerce Delivery Order API couriers.
 *
 * Courier codes are from the official Komerce documentation (Store Order:
 * "JNE, SICEPAT, SAP, IDEXPRESS, J&T"; 3PL availability table lists JNE,
 * SAP, IDExpress, SiCepat, J&T, Lion, GoSend, SPX). Pos Indonesia and TIKI
 * are quoted at checkout through RajaOngkir rates but are NOT Komerce
 * delivery couriers, so they are explicitly marked unsupported for
 * automatic booking. Whether they stay in checkout as manual-only couriers
 * is a product decision that has not been taken yet; this stage does not
 * change checkout behaviour.
 *
 * Service types are deliberately NOT mapped statically here. Komerce
 * examples show route-dependent codes (REG19, REG23) alongside GOKIL,
 * REGULER, and INSTANT, and the docs say the shipping type comes from the
 * calculate step. The exact service type for an order must therefore be
 * resolved from Komerce's calculate response at booking time (stage 4b);
 * any static guess would be unverified.
 */
class KomerceCourierMap
{
    /**
     * Checkout courier code => Komerce courier code, or null when the
     * courier cannot be booked through Komerce.
     *
     * @var array<string, string|null>
     */
    private const COURIERS = [
        'jne' => 'JNE',
        'sicepat' => 'SICEPAT',
        'jnt' => 'J&T',
        'pos' => null,
        'tiki' => null,
        'other' => null,
    ];

    public function supportsFulfillment(string $checkoutCourier): bool
    {
        return $this->providerCourier($checkoutCourier) !== null;
    }

    public function providerCourier(string $checkoutCourier): ?string
    {
        return self::COURIERS[strtolower(trim($checkoutCourier))] ?? null;
    }

    /** @return list<string> Checkout courier codes Komerce can book. */
    public function supportedCouriers(): array
    {
        return array_keys(array_filter(self::COURIERS));
    }

    /** @return list<string> Checkout courier codes that stay manual-only. */
    public function unsupportedCouriers(): array
    {
        return array_keys(array_filter(self::COURIERS, static fn (?string $code): bool => $code === null));
    }
}
