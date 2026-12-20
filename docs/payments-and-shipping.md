# Payment and shipping setup

## Extensible integration architecture

Payment drivers implement `App\Contracts\Payments\PaymentGateway` and are registered in `config/payments.php`. Enable a driver through `PAYMENT_GATEWAYS_ENABLED` and select the default with `PAYMENT_GATEWAY`. To add another gateway, install its optional Composer package (if needed), implement the contract, register the class in `drivers`, and enable it. To disable or uninstall a gateway, remove it from the enabled list and remove its driver registration before removing its package. Order and payment transaction records remain provider-neutral.

Shipping rate drivers implement `App\Contracts\Shipping\ShippingProvider` and are selected through `SHIPPING_PROVIDER` and `config/shipping.php`. Courier fulfillment (booking/pickup/label/tracking) has its own contract, `App\Contracts\Shipping\FulfillmentProvider`, selected through `FULFILLMENT_PROVIDER`; see the stage 4a section below. Both can be changed independently from the payment gateway and from each other.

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

The manual flow above remains available for every order, and is still the
only option for couriers Komerce cannot book (Pos Indonesia, TIKI). For
JNE, SiCepat, and J&T orders the merchant can instead book through the
Komerce aggregator (stage 4b, below), and its status then syncs
automatically (stage 4c, below). What is **not** implemented yet:
partial shipments, return shipping, and COD checkout.

## Courier aggregator fulfillment (stage 4a: contract and schema)

Stage 4 integrates the Komerce Delivery Order API (booking, pickup, label,
tracking) in sub-stages. Stage 4a landed the foundation:

- `App\Contracts\Shipping\FulfillmentProvider` (`bookShipment`,
  `requestPickup`, `cancelShipment`, `printLabel`, `trackShipment`) is
  separate from the rate contract, so quoting and fulfillment can use
  different providers. Drivers register under `shipping.fulfillment` in
  `config/shipping.php`, selected by `FULFILLMENT_PROVIDER`; resolving an
  unconfigured driver fails with a friendly
  `FulfillmentUnavailableException` pointing at the manual flow.
- Credentials come from `KOMERCE_API_KEY` / `KOMERCE_BASE_URL`. The base URL
  defaults to the Komerce sandbox
  (`https://api-sandbox.collaborator.komerce.id`); production is
  `https://api.collaborator.komerce.id`. The RajaOngkir rate key is not
  automatically a Shipping API key — verify coverage in the Komerce
  dashboard (collaborator.komerce.id, API key settings) and use a sandbox
  key with the sandbox base URL.
- `shipments` gained nullable provider bookkeeping columns (`provider`,
  `provider_order_no` unique per provider, `label_url`, `provider_status`,
  `booked_at`, `pickup_scheduled_at`, `cancelled_at`); manual shipments keep
  them null. The new `shipment_events` table stores provider tracking
  milestones under the same composite `(store_id, order_id)` /
  `(store_id, shipment_id)` tenant integrity as `shipments`.
- `KomerceCourierMap` maps checkout couriers to Komerce couriers
  (jne→JNE, sicepat→SICEPAT, jnt→J&T). Pos Indonesia and TIKI are quoted at
  checkout but are not Komerce delivery couriers, so they are explicitly
  unsupported for automatic booking; whether they stay as manual-only
  checkout couriers is an undecided product question and checkout behaviour
  is unchanged. Service types are not mapped statically: Komerce codes are
  route-dependent (for example REG19/REG23) and come from its calculate
  step, so stage 4b resolves the exact type at booking time.
- Stores can now save pickup shipper identity (name, phone, full address)
  in store settings, next to the shipping origin. The phone is normalized
  to the 0/62 digit format Komerce accepts (+62 is rejected by Komerce);
  the three fields are all-or-nothing. The merchant dashboard warns while
  they are incomplete. Stores without them keep full manual fulfillment.

## Courier aggregator fulfillment (stage 4b: Komerce driver)

Stage 4b implements `KomerceFulfillmentProvider` against the Komerce
Delivery Order API and adds a merchant "Courier booking" panel on the
order page. It is verified with HTTP-fake tests built from the official
documentation shapes only — **it has not run against the real Komerce
sandbox yet** (that is the stage 4d demo, which needs a sandbox
`KOMERCE_API_KEY` from the platform owner's Komerce dashboard). Configure:

```dotenv
FULFILLMENT_PROVIDER=komerce
KOMERCE_API_KEY=<redacted>
KOMERCE_BASE_URL=https://api-sandbox.collaborator.komerce.id
```

Keep the sandbox base URL until the sandbox demo passes; production
(`https://api.collaborator.komerce.id`) books real shipments and deducts
the real dashboard balance. The balance is held by the platform account,
like the Midtrans keys; per-merchant credentials are a later stage.

How a booking runs:

1. For a paid, processing order whose courier Komerce supports (JNE,
   SiCepat, J&T) and whose store pickup settings are complete, the
   merchant picks a pickup date/time (at least 90 minutes ahead) and
   vehicle (Motor max 5 kg, Truk required from 10 kg) and clicks
   **Book courier pickup**. Rules are validated server-side before any
   provider call.
2. The driver resolves the exact Komerce service type from its calculate
   endpoint, matching the courier/service snapshot from checkout (exact
   code first, then prefix, e.g. REG -> REG23). No match fails friendly
   and the manual flow stays available.
3. Store Order is created with `payment_method: BANK TRANSFER` (orders are
   already paid through Midtrans; COD is out of scope), so the shipping
   cost is deducted from the platform Komerce balance. Insufficient
   balance, provider validation errors, and network failures surface as
   merchant-readable messages and leave no half-booked shipment.
4. Pickup is requested immediately after booking, because Komerce only
   issues the AWB in the pickup response. The shipment therefore starts
   as `booked` with a `provider_order_no` and a null `tracking_number`
   (the column is nullable since stage 4b; manual shipments still always
   carry one), then becomes `pickup_scheduled` with the AWB mirrored onto
   the order for the customer tracking page. The order stays `processing`
   until the merchant marks it shipped through the existing flow.
5. Booking is idempotent per order: retries and double clicks never create
   a second courier order or balance deduction. If pickup scheduling
   fails after booking, the booking is kept and pickup can be retried.
6. **Print label** generates the PDF label (thermal page_5) after pickup
   is scheduled and stores it on the private disk; only the owning
   store's merchant can download it. **Cancel booking** cancels at
   Komerce before shipment (Bank Transfer balance is refunded by Komerce
   automatically), returns the order to processing, and clears the AWB
   mirror. **Refresh tracking** pulls the AWB history into
   `shipment_events` without duplicates and applies the latest status
   through the same path as the automatic sync in stage 4c.

Not yet verified against the real sandbox: the exact calculate request
parameter names (the official page documents the response, not the
request fields — the driver sends the Store Order field names for the
same concepts and parses defensively), whether the platform's existing
Komerce key covers the Shipping API, sandbox pickup availability per
courier (docs note only JNE pickup in sandbox), and label/cancel
behaviour with a real balance. None of these can book a real shipment
while the base URL stays on the sandbox.

## Automatic status sync (stage 4c: webhook + polling reconciliation)

Provider shipments no longer depend on the merchant pressing Refresh
tracking or marking shipped/delivered by hand. Two channels feed the
same monotonic, idempotent status application
(`ShipmentStatusSyncService`), so they can never diverge or move an
order backwards:

1. **Webhook (push).** Set a random `KOMERCE_WEBHOOK_SECRET` in `.env`
   and register this URL with Komerce as the webhook handler:

   ```
   https://your-app-domain.com/webhooks/komerce/<KOMERCE_WEBHOOK_SECRET>
   ```

   Komerce posts a JSON payload of `{order_no, cnote, status}` (the
   documented statuses are Indonesian: `Diajukan`, `Dijemput`,
   `Dikirim`, `Dibatalkan`, `Selesai`) and expects a 200 response. The
   official documentation describes **no signature scheme** ("you may
   implement signature validation if supported"), so authenticity
   rests on layered defences: the shared secret in the URL path
   (compared with `hash_equals`, failing closed when the secret is not
   configured), the payload having to match one of our own
   `provider_order_no`/AWB pairs, monotonic idempotent transitions (a
   replayed or forged payload cannot move an order backwards or notify
   the customer twice), and the polling reconciliation below
   re-checking status against the provider API. Unknown orders are
   acknowledged with 200 and change nothing. Registering the URL with
   Komerce itself (their `PUT /webhook`) is a one-time account action;
   the app only receives.
2. **Polling reconciliation (pull).** `php artisan
   shipments:reconcile-status` polls the AWB history of every
   non-terminal provider shipment and applies the latest status. It
   runs on the scheduler every fifteen minutes without overlapping,
   mirroring `payments:reconcile-pending`. This is the path for
   localhost/no-tunnel setups and the safety net when a webhook is
   lost. Without `KOMERCE_API_KEY` it is a no-op.

Status mapping lives in `KomerceStatusMap`: `Diajukan` → booked,
`Dijemput` → shipped (the courier has collected the parcel), `Dikirim`
→ in_transit, `Selesai` → delivered, `Dibatalkan` → cancelled (only
before shipment; the order returns to processing and the AWB mirror is
cleared), plus English equivalents for the AWB-history vocabulary.
An unrecognised provider status is recorded as a `provider_update`
event with the raw `provider_status` and changes nothing else, until
the vocabulary is verified against the real sandbox. When the order
itself moves to shipped/delivered, the existing customer email/WhatsApp
notifications are queued through the same deduplicated delivery rows
as the manual flow, so automatic and manual transitions can never
notify twice. The customer tracking page shows the mirrored AWB,
timestamps, and the `shipment_events` history.

Not yet verified against the real sandbox (stage 4d): the exact
webhook payload Komerce sends in practice (extra fields, timestamp
presence), whether a signature/secret mechanism exists beyond the
documentation, the full provider status vocabulary, and webhook
registration behaviour on the account. Until then the secret-path
defence plus polling reconciliation is the honest security posture,
and the base URL stays on the sandbox.
