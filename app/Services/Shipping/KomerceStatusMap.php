<?php

namespace App\Services\Shipping;

use App\Models\Shipment;

/**
 * Maps Komerce provider statuses to internal shipment statuses (stage 4c).
 *
 * The official webhook documentation names the Indonesian statuses
 * 'Diajukan' (submitted), 'Dijemput' (picked up), 'Dikirim' (sent),
 * 'Dibatalkan' (cancelled) and 'Selesai' (completed). The English
 * equivalents below cover the AWB-history vocabulary the driver already
 * parses. Anything not listed here is deliberately unmapped: the raw
 * provider status is recorded, but no internal status changes, until the
 * vocabulary is verified against the real sandbox (stage 4d).
 */
class KomerceStatusMap
{
    /** @var array<string, string> */
    private const MAP = [
        'diajukan' => Shipment::STATUS_BOOKED,
        'submitted' => Shipment::STATUS_BOOKED,
        'booked' => Shipment::STATUS_BOOKED,
        'menunggu_penjemputan' => Shipment::STATUS_PICKUP_SCHEDULED,
        'pickup_scheduled' => Shipment::STATUS_PICKUP_SCHEDULED,
        // 'Dijemput' means the courier has collected the parcel, so the
        // order is shipped from the customer's point of view.
        'dijemput' => Shipment::STATUS_SHIPPED,
        'picked_up' => Shipment::STATUS_SHIPPED,
        'shipped' => Shipment::STATUS_SHIPPED,
        'dikirim' => Shipment::STATUS_IN_TRANSIT,
        'dalam_pengiriman' => Shipment::STATUS_IN_TRANSIT,
        'in_transit' => Shipment::STATUS_IN_TRANSIT,
        'on_transit' => Shipment::STATUS_IN_TRANSIT,
        'sedang_diantar' => Shipment::STATUS_OUT_FOR_DELIVERY,
        'dalam_pengantaran' => Shipment::STATUS_OUT_FOR_DELIVERY,
        'out_for_delivery' => Shipment::STATUS_OUT_FOR_DELIVERY,
        'selesai' => Shipment::STATUS_DELIVERED,
        'terkirim' => Shipment::STATUS_DELIVERED,
        'diterima' => Shipment::STATUS_DELIVERED,
        'delivered' => Shipment::STATUS_DELIVERED,
        'dibatalkan' => Shipment::STATUS_CANCELLED,
        'cancelled' => Shipment::STATUS_CANCELLED,
        'canceled' => Shipment::STATUS_CANCELLED,
        'retur' => Shipment::STATUS_RETURNED,
        'dikembalikan' => Shipment::STATUS_RETURNED,
        'returned' => Shipment::STATUS_RETURNED,
    ];

    public function map(?string $providerStatus): ?string
    {
        if ($providerStatus === null) {
            return null;
        }

        return self::MAP[$this->normalize($providerStatus)] ?? null;
    }

    public function normalize(string $providerStatus): string
    {
        return str_replace(['-', ' '], '_', mb_strtolower(trim($providerStatus)));
    }
}
