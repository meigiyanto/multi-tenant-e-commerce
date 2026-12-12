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
SHIPPING_TRACKING_ENABLED=false
```

Each Store must have an origin destination ID in its `settings` JSON. Search for the merchant's origin using RajaOngkir's domestic destination endpoint, then save the returned ID:

```php
$store = App\Models\Store::findOrFail($storeId);
$settings = $store->settings ?? [];
data_set($settings, 'shipping.origin_destination_id', 12345);
$store->update(['settings' => $settings]);
```

Replace `12345` with the real subdistrict destination ID returned by the API. Store origin is deliberately tenant-specific; do not use a single global origin for every Store.

Product weight is stored in grams in `products.weight_grams` and defaults to 1000 grams for existing products. Update product weights to improve quote accuracy. Checkout calculates total package weight from product weight multiplied by quantity, asks RajaOngkir for available services, and recalculates the selected courier/service on the server before creating the order. The final destination, courier, service, weight, and shipping amount are snapshotted on the order.

RajaOngkir Shipping Cost API uses live rates; its dashboard Sandbox/Live switch does not make shipping-cost requests sandboxed. The adapter requests each configured courier separately and caches matching quotes for 90 seconds, so choose the courier list with the account's API quota in mind. Confirm API quota and pricing with the RajaOngkir account before enabling it for a high-traffic Store. Rate calculation only retrieves prices and does not create a courier shipment or AWB.

## Shipment booking and simulation

A rate quote does not create a shipment or AWB. In non-production environments, a Store owner can create a simulated booking for a paid order in processing status after a courier and service have been selected. The generated reference starts with `SIM-`, is stored as the order tracking number, and is explicitly marked as `simulation`. It is not a courier-issued AWB and must never be handed to a carrier.

The simulation action is blocked when the application environment is `production`. Live booking is intentionally not implemented by the RajaOngkir adapter in this release: the existing RajaOngkir integration supports rate calculation and tracking only. Do not enable live booking or treat a simulated reference as a real shipment. A production booking adapter must be added only after the selected courier/provider's official booking API, account requirements, pickup flow, cancellation behavior, and credentials have been verified.

## Customer shipment tracking

Live courier tracking is disabled by default. The tracking page continues to show the order's internal status history and any saved tracking number, but it will not contact RajaOngkir for simulated shipments or while the application is in local, testing, or other non-production environments. The controller calls the live tracking API only when both conditions are true: the application environment is `production` and `SHIPPING_TRACKING_ENABLED=true`.

Keep `SHIPPING_TRACKING_ENABLED=false` in development and testing. Enable it in production only after the merchant is ready to track genuine courier shipments and has configured the correct RajaOngkir API key. The API request is made server-side and sends the AWB, courier code, and last five digits of the recipient phone number required by RajaOngkir. If the recipient phone number is missing or has fewer than five digits, the integration skips the request.

The tracking response is cached for five minutes. Tracking an AWB only reads courier history; it does not book a shipment, request pickup, or create a physical delivery order. A real shipment must be prepared and booked through a separate merchant-approved shipping workflow.

Checkout stores the courier's ETD string on the order. When the merchant marks the order as shipped, the application derives an estimated arrival date range from that ETD. This is an estimate, not a guaranteed delivery date; actual delivery progress is shown separately from the courier's AWB manifest when the courier provides tracking data.

## Store order preparation

After payment is confirmed, the Store dashboard provides a persisted preparation checklist: verify item names and quantities, verify stock, pick products, inspect quality, pack the order, prepare shipping documents, and confirm handover readiness. The Store records actual package weight, dimensions, package count, and internal preparation notes separately from the checkout shipping quote snapshot.

Preparation moves from `not_started` to `in_progress` and then `ready`. The server requires every checklist item to be complete before an order can be marked ready. A paid order cannot be marked shipped or have a simulated shipment booked until preparation is ready. Preparation data cannot be edited after a shipment booking has been recorded. This workflow does not deduct inventory again, create a live courier booking, or generate a real AWB.

## Order lifecycle timeline

The customer tracking page and merchant order detail share the same lifecycle presentation. It combines the order creation time, payment transaction, shipment booking/tracking fields, order status history, courier manifest events (when live tracking is enabled), and the latest return/refund request. Pending stages are shown as pending; the application does not invent courier pickup, sorting, or administration events that the carrier has not supplied.

A simulated shipment is clearly labeled as a simulation and is excluded from live tracking. Courier manifest lookups are performed only in production when `SHIPPING_TRACKING_ENABLED=true`, and are cached for five minutes. Return/refund milestones are based on the recorded request, review, return receipt, inspection, and resolution timestamps. Inventory is restored only when the existing return-inspection workflow records an accepted return; rejected goods are not shown as restored to sellable stock. Reverse-shipment booking is not yet integrated.


## Shipment handover

After preparation is marked ready, the store records the physical handover to the courier. The handover form records the method (courier pickup or store drop-off), tracking number, optional receiving officer, receipt/reference, notes, and timestamp. The order moves to `shipped` only through this handover workflow; the legacy direct status transition is rejected. The delivery ETA is calculated from the configured courier estimate when the handover is confirmed.

Development can record a clearly labeled simulated handover only for a simulated shipment booking. It never contacts a courier provider and must not be treated as a real package receipt. Production rejects simulated handovers. Real pickup/drop-off records are merchant attestations; a provider webhook or verified tracking event should be integrated later if automatic proof of courier acceptance is required.


## Simulated shipment progress

In non-production environments, orders handed over with the `simulation` method can advance through persisted tracking events: courier received, sorting, arrival at destination hub, and out for delivery. Store staff advances one event at a time from the order detail page. The customer tracking page then offers a signed-token receipt confirmation; confirming receipt changes the order to `delivered` and records a final simulation event. These events are explicitly labeled as simulation, do not represent real courier activity, and never call courier booking or tracking APIs. The simulation service rejects all actions in production.
