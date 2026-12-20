<?php

namespace App\Contracts\Shipping;

use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Models\Shipment;
use DateTimeInterface;

/**
 * Courier fulfillment (booking, pickup, label, tracking) through an
 * aggregator API. This is deliberately separate from the rate contract
 * {@see ShippingProvider} so quoting and fulfillment can use different
 * providers.
 *
 * Stage 4a defines this contract, its configuration, and the schema it
 * needs; no driver is implemented yet, so resolving the configured driver
 * fails with {@see FulfillmentUnavailableException} until stage 4b lands
 * the Komerce driver. The manual fulfillment flow stays available.
 */
interface FulfillmentProvider
{
    /**
     * Book a shipment with the courier aggregator. Implementations must be
     * idempotent per order: retrying a booking for an order that already
     * has a provider order must not create a second courier order (or a
     * second balance deduction).
     *
     * @param  array<string, mixed>  $payload  Provider-neutral booking data
     *                                         (shipper, receiver, courier,
     *                                         service, items, weight).
     * @return array{provider_order_no: string, tracking_number: string|null, provider_status: string|null, raw: array<string, mixed>}
     *
     * @throws FulfillmentUnavailableException
     */
    public function bookShipment(Shipment $shipment, array $payload): array;

    /**
     * Schedule courier pickup for a booked shipment.
     *
     * @return array{pickup_scheduled_at: DateTimeInterface, provider_status: string|null, raw: array<string, mixed>}
     *
     * @throws FulfillmentUnavailableException
     */
    public function requestPickup(Shipment $shipment, DateTimeInterface $pickupAt, string $vehicle): array;

    /**
     * Cancel a booked shipment before pickup.
     *
     * @return array{provider_status: string|null, raw: array<string, mixed>}
     *
     * @throws FulfillmentUnavailableException
     */
    public function cancelShipment(Shipment $shipment): array;

    /**
     * Generate the printable shipping label (AWB) for a booked shipment.
     *
     * @return array{label_url: string, tracking_number: string|null, raw: array<string, mixed>}
     *
     * @throws FulfillmentUnavailableException
     */
    public function printLabel(Shipment $shipment, string $format = 'page_5'): array;

    /**
     * Fetch the current tracking history for a booked shipment.
     *
     * @return list<array{status: string, description: string|null, occurred_at: DateTimeInterface|null, raw: array<string, mixed>}>
     *
     * @throws FulfillmentUnavailableException
     */
    public function trackShipment(Shipment $shipment): array;
}
