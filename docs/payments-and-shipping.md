# Payment and shipping setup

## Extensible integration architecture

Payment drivers implement `App\Contracts\Payments\PaymentGateway` and are registered in `config/payments.php`. Enable a driver through `PAYMENT_GATEWAYS_ENABLED` and select the default with `PAYMENT_GATEWAY`. To add another gateway, install its optional Composer package (if needed), implement the contract, register the class in `drivers`, and enable it. To disable or uninstall a gateway, remove it from the enabled list and remove its driver registration before removing its package. Order and payment transaction records remain provider-neutral.

Shipping drivers implement `App\Contracts\Shipping\ShippingProvider` and are selected through `SHIPPING_PROVIDER` and `config/shipping.php`. The shipping provider can be changed independently from the payment gateway.

## Midtrans

Midtrans is the default payment gateway. Configure these server-side environment variables:

```dotenv
PAYMENT_GATEWAY=midtrans
PAYMENT_GATEWAYS_ENABLED=midtrans
MIDTRANS_SERVER_KEY=your-server-key
MIDTRANS_CLIENT_KEY=your-client-key
MIDTRANS_SIGNATURE_SECRET_KEY=your-signature-secret-key
MIDTRANS_IS_PRODUCTION=false
```

Use Sandbox credentials while developing. Set `MIDTRANS_IS_PRODUCTION=true` only after the merchant account is approved for production. Never expose Server Key or Signature Secret Key to frontend code. In this first implementation, environment credentials are platform-wide and shared by all Stores. If each merchant must settle payments into their own Midtrans account, add encrypted per-Store credentials and a Store payment-settings UI in a later iteration; the gateway contract and registry are already separated from checkout.

Configure the Midtrans Payment Notification URL to:

```
https://your-app-domain.com/payments/midtrans/notification
```

The notification handler validates `signature_key` using the separate Signature Secret Key, checks the notified amount against the stored transaction, and processes each transaction idempotently. A successful payment deducts the reserved inventory and moves the order to processing. Failed or expired payments cancel the order and release its inventory reservation. The Midtrans dashboard must point to a publicly reachable HTTPS URL.

## RajaOngkir

RajaOngkir is the default shipping-rate provider. Configure:

```dotenv
SHIPPING_PROVIDER=rajaongkir
RAJAONGKIR_API_KEY=your-api-key
RAJAONGKIR_BASE_URL=https://rajaongkir.komerce.id/api/v1
RAJAONGKIR_COURIERS=jne,sicepat,jnt,pos,tiki
```

Each Store must have an origin destination ID in its `settings` JSON. Search for the merchant's origin using RajaOngkir's domestic destination endpoint, then save the returned ID:

```php
$store = App\Models\Store::findOrFail($storeId);
$settings = $store->settings ?? [];
data_set($settings, 'shipping.origin_destination_id', 12345);
$store->update(['settings' => $settings]);
```

Replace `12345` with the real subdistrict destination ID returned by the API. Store origin is deliberately tenant-specific; do not use a single global origin for every Store.

Product weight is stored in grams in `products.weight_grams` and defaults to 1000 grams for existing products. Package dimensions (`length_cm`, `width_cm`, `height_cm`) are optional but must be filled together in the catalog form; when present, the chargeable weight per product is the greater of actual weight and volumetric weight using the standard Indonesian courier divisor of 6000 (L x W x H in cm / 6000 = kg). Checkout calculates total chargeable package weight multiplied by quantity, asks RajaOngkir for available services, and recalculates the selected courier/service on the server before creating the order. The final destination, courier, service, weight, and shipping amount are snapshotted on the order.

## Shipping data prerequisites

- **Customer addresses carry a verified courier destination.** When a customer saves an address and selects a destination from the RajaOngkir search, the server verifies the destination ID against the provider and stores the provider's canonical label (`customer_addresses.shipping_destination_id` / `shipping_destination_label`); client-sent labels are never trusted. Checkout prefills that destination, and if the customer picks a different one for an order it is verified the same way and stored back on the saved address. Addresses created before this existed keep working: checkout asks for a destination once and saves it back.
- **Store shipping origin is required before activation.** A store cannot transition to `active` until `shipping.origin_destination_id` is set in store settings (searchable destination picker). Draft stores keep full dashboard access so the merchant can complete setup. The store dashboard warns while the origin, the platform RajaOngkir API key, or the platform Midtrans keys are missing; only the presence of configuration is reported, never credential values.
- **Demo seed data** sets a demo origin (Gambir, Jakarta Pusat) on seeded stores so a fresh install can activate a store and quote rates once a real `RAJAONGKIR_API_KEY` is configured. Change the origin in store settings to the merchant's real location before taking real orders; without a real API key, destination search and rate calculation still fail honestly instead of inventing rates.

RajaOngkir Shipping Cost API uses live rates; its dashboard Sandbox/Live switch does not make shipping-cost requests sandboxed. The adapter requests each configured courier separately and caches matching quotes for 90 seconds, so choose the courier list with the account's API quota in mind. Confirm API quota and pricing with the RajaOngkir account before enabling it for a high-traffic Store.

## Manual fulfillment (current stage)

Shipping rates are quoted through RajaOngkir, but parcels are **not** booked
with a courier by the system yet. Fulfillment is manual and works like this:

1. After payment is confirmed, the order moves to `processing`.
2. The merchant hands the parcel to the courier outside the system (drop-off
   or the courier's own pickup channel) and receives a tracking number
   (resi/AWB) on the courier receipt.
3. In the merchant order page, the merchant records the shipment: courier
   (prefilled from the checkout snapshot, correctable), service, and the
   tracking number. The tracking number format is validated per courier, a
   `shipments` record is created, and the order moves to `shipped` in the
   same transaction.
4. The customer sees the courier, service, tracking number, shipment status,
   and shipped/delivered timestamps on the order tracking page, plus a link
   to the courier's official tracking page (JNE, SiCepat, J&T Express, Pos
   Indonesia, or TIKI) where they enter the tracking number to see the parcel
   journey. Shipped/delivered notifications include the tracking number and
   that link. None of these couriers exposes a verified deep link embedding
   the tracking number, so the link opens the official tracking page rather
   than a pre-filled result.
5. When the parcel arrives, the merchant marks the order `delivered` with a
   confirmation note; the shipment record is updated with `delivered_at`.

What is **not** implemented yet: courier booking/pickup requests, AWB/label
generation, courier tracking API or webhook status sync, partial shipments,
and return shipping. Shipment status therefore reflects merchant declarations,
not live courier events. A future aggregator integration (booking, pickup,
webhooks) can build on the `shipments` entity without changing the customer
tracking experience.
