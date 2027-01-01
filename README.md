# Multi-Tenant E-Commerce

A multi-tenant e-commerce platform built with Laravel 13, Inertia, and
React 19. Teams own stores; each store gets its own storefront on a
subdomain (or a verified custom domain), its own catalog, customers,
orders, payment credentials, and shipping setup — all in a single
database, isolated by `store_id` and composite foreign keys.

> **Status, honestly:** the core order → payment → shipment → delivered
> flow is verified end to end in sandbox (live RajaOngkir shipping rates,
> Midtrans Snap sandbox payment, shipment tracking). Courier booking
> automation (Komerce Delivery API) and per-merchant credentials are
> implemented and test-verified with HTTP fakes, but have not yet been
> exercised against a real merchant account. This project is not yet
> production-ready; the remaining gaps are listed at the bottom.

| Area | State |
| --- | --- |
| Catalog, cart, checkout, merchant dashboard | Working, test-covered |
| Shipping rates (RajaOngkir) | Live rates verified in sandbox demo |
| Payment (Midtrans Snap) | Sandbox only; no production keys, public webhook never received a real delivery |
| Courier booking/tracking (Komerce) | Implemented, HTTP-fake tested only; no real courier account exercised |
| Delivery to customer | Manual tracking record, or dummy simulation with POD — no real courier proof of delivery yet |
| Pos Indonesia / TIKI | Quotable at checkout, not bookable via Komerce; product decision open |
| COD, partial shipments, return-shipping rates | Not implemented |
| Production operations (server/domain/SSL, backups, monitoring, prod email/WhatsApp) | Not done |

## Screenshots

Taken from the running app with freshly seeded demo data
(`migrate:fresh --seed`, offline generated product images), not
mockups. Product pictures are generated demo SVGs, and the merchant
dashboard honestly shows its setup warnings because no API keys are
configured in the demo.

![Platform landing page](docs/screenshots/landing.png)

Storefront catalog via the single-host path demo
(`/toko/belanjaku/shop`); path mode is catalog browsing only, buying
stays on the store subdomain.

![Storefront shop, path demo](docs/screenshots/storefront-shop.png)

![Product detail with variants](docs/screenshots/product-detail.png)

![Merchant dashboard with setup warnings](docs/screenshots/merchant-dashboard.png)

![Merchant product catalog](docs/screenshots/merchant-catalog.png)

Dummy delivery simulation order, delivered with proof of delivery
through the real webhook handler. Labelled SIMULASI everywhere; it
proves the mechanism, not that a real parcel arrived.

![Simulation order delivered with POD timeline](docs/screenshots/simulation-order.png)

## Architecture

- **Tenancy, hand-rolled (no tenancy package).** Single database; tenant
  identity is the store, resolved from the storefront subdomain or custom
  domain by middleware. Business tables carry `store_id`, and composite
  foreign keys such as `(store_id, order_id)` make cross-store relations
  impossible at the database level. A Team layer sits above stores: one
  team can own several stores, with its own membership and permissions.
- **Two identity worlds.** Platform/merchant users live in `users`;
  storefront customers live in `customers` behind a separate guard.
  Customer identity is store-scoped — the same email may exist in
  multiple stores.
- **Driver-based integrations.** Payment gateways implement a
  `PaymentGateway` contract (Midtrans included); shipping rates implement
  `ShippingProvider` (RajaOngkir/Komerce); courier fulfillment implements
  a separate `FulfillmentProvider` contract (Komerce Delivery API), so
  rates and fulfillment can come from different providers.
- **Per-merchant credentials.** Midtrans, Komerce, and RajaOngkir
  credentials can be stored per store, encrypted at rest, and are never
  shown back in the UI. A store that has not configured its own
  credentials falls back to platform credentials from `.env` — explicitly,
  with a dashboard warning, never silently.

## What works today

- Storefront per store: catalog with variants, cart, checkout with live
  RajaOngkir rates (server-recalculated, volumetric weight with the
  Indonesian courier divisor of 6000), customer accounts and addresses
  with provider-verified shipping destinations.
- Payments via Midtrans Snap with signed notification handling,
  idempotent processing, inventory reservation/release, and a
  reconciliation command for pending transactions.
- Merchant dashboard: products, orders, customers, promotions, returns,
  store settings, domain management, and credential settings.
- Fulfillment, two honest paths:
  - **Manual** — merchant ships outside the system and records the
    courier tracking number (format-validated per courier); customers
    see status, tracking number, and a link to the courier's official
    tracking page.
  - **Automated (Komerce)** — idempotent courier booking, scheduled
    pickup that issues the AWB, private label PDF, cancellation, and
    status sync via webhook plus a polling reconciliation command.
- Notifications by email and WhatsApp (Fonnte) for order lifecycle
  events, deduplicated across manual and automated transitions.
- **Delivery simulation (dummy, clearly labelled SIMULASI)** — a local
  command walks a demo order through booking → pickup → in transit →
  out for delivery → delivered with proof of delivery (POD), sending
  sample payloads through the real Komerce webhook handler, plus a
  customer "order received" confirmation and a 3-day complaint window.
  It proves the mechanism, not that a real parcel arrived; see
  [docs/delivery-simulation.md](docs/delivery-simulation.md). Run it
  with `php artisan shipping:simulate-delivery --fresh --all` (or
  without `--all` to advance one step at a time). It refuses to run in
  production and needs no courier or payment keys.
- Store lifecycle guards: a store cannot activate before its shipping
  origin is set, and the dashboard warns while origin, pickup address,
  or credentials are incomplete.

## Verified, and how

- **Test suite:** 390 tests, green in CI (GitHub Actions: tests,
  frontend build, GitGuardian) against MariaDB, including PHPStan
  level 7 with zero errors. Tenant isolation, credential
  encryption, webhook idempotency, and booking idempotency are covered.
- **Sandbox end-to-end run (2026-12-20):** seeded demo store, live
  RajaOngkir rate (JNE REG Rp18.000, Gambir → Bandung), order created,
  paid through Midtrans Snap sandbox, confirmed via reconciliation,
  shipped with a manual tracking record, tracked by the customer, and
  delivered. The full runbook and results are in
  [docs/demo-sandbox.md](docs/demo-sandbox.md).
- **Delivery simulation run:** the dummy chain above reaches
  `delivered` only via a POD event through the webhook handler;
  delivered without POD is rejected and a second POD never overwrites
  the first. This is mechanism proof with sample data, not courier
  proof.
- **Not yet exercised against real accounts:** Komerce courier booking
  (its Shipping Delivery API requires the Enterprise plan, so the live
  sandbox demo was deliberately skipped), per-merchant Midtrans/Komerce
  credentials, and the public-HTTPS webhook paths for both providers.

## Local install

Requires PHP 8.4.1+ (`composer.json` requires `^8.4.1`, matching the
committed lockfile), MariaDB, and Node.js.

```bash
composer install
npm install
cp .env.example .env   # set DB_* to a MariaDB database you created
php artisan key:generate
php artisan migrate:fresh --seed
php artisan storage:link   # serves uploaded product images from /storage
npm run build              # without this the pages render unstyled
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work # second terminal
php artisan schedule:work # third terminal: payment/shipment reconciliation
```

Asset and product-image URLs are host-agnostic (relative `/storage/...`
plus trusted loopback/private proxies), so the app also renders styled
with working images behind a Cloudflare Tunnel without changing
`APP_URL` on every tunnel restart. The public storefront itself is
subdomain-based (`{store}.{root_domain}`), so it still needs wildcard
DNS or local host mapping. For a single-host tunnel demo, a
path-based fallback serves the catalog at `/toko/{slug}`,
`/toko/{slug}/shop`, and `/toko/{slug}/products/{product-slug}` on
the tunnel host itself, e.g.
`https://<tunnel-host>/toko/belanjaku/shop`. Path mode is catalog
browsing only: cart, checkout, and customer account stay on the
subdomain storefront so per-store customer sessions are never mixed
on a shared host.

For local development, `npm run dev:all` runs Laravel and the Vite dev
server together. Do not share that mode through a tunnel: Vite dev
writes `public/hot` pointing at `http://127.0.0.1:5173`, so visitors'
browsers try to load JS/CSS from their own machine and the pages render
unstyled with no JavaScript behaviour. To share the app through a
Cloudflare Tunnel, use the production build instead:

```bash
npm run demo:tunnel   # removes public/hot, builds assets, serves Laravel
cloudflared tunnel --url http://127.0.0.1:8000   # second terminal
```

`demo:tunnel` deliberately runs no Vite dev server, so Laravel serves
the built `/build/assets/...` files from the tunnel host itself.

Demo seeding is offline by default: product images are generated
local SVGs, no network download. Set `SEED_DOWNLOAD_IMAGES=true`
before seeding to download the curated Unsplash photos instead.
If a product image file is missing from storage (for example the
local project was deleted and re-cloned while the database survived),
the app shows a local placeholder instead of a broken image; the
database record is left untouched.

Seeded demo storefront: `http://nuvora-1.localhost:8000/`

| Role | URL | Email | Password |
| --- | --- | --- | --- |
| Merchant (Nuvora admin) | `http://127.0.0.1:8000/login` | `admin@nuvora.test` | `DemoStore2026!` |
| Customer (Nuvora) | `http://nuvora-1.localhost:8000/account/login` | `andi.pratama.demo@nuvora.test` | `DemoCustomer2026!` |

Without Midtrans sandbox credentials and a RajaOngkir API key in `.env`
(or per-store credentials in merchant settings), checkout stops honestly
at shipping-rate calculation and the merchant dashboard warns that setup
is incomplete — no invented rates or statuses. Required configuration,
the demo scenario, and localhost webhook options are documented in
[docs/demo-sandbox.md](docs/demo-sandbox.md) and
[docs/payments-and-shipping.md](docs/payments-and-shipping.md).

Run the tests with `php vendor/bin/phpunit` against a MariaDB test
database as configured in `phpunit.xml`.

## Remaining gaps before production

- Live Komerce booking/pickup/label/tracking demo (Enterprise plan) and
  business verification for production access.
- Midtrans production approval per merchant; merchants must register
  their own notification/webhook URLs with each provider.
- Pos Indonesia and TIKI are quotable at checkout but cannot be booked
  through Komerce; the product decision (drop them or keep them manual)
  is still open.
- No COD checkout, partial shipments, or return-shipping rates yet.
- Production operations: backups, monitoring, production email/WhatsApp,
  and a dedicated security review have not been done.

## Development history

Built in audited, user-approved stages: honest manual fulfillment,
shipping data prerequisites, a verified sandbox demo, test-suite repair,
Komerce fulfillment (contract/schema → driver → webhook/reconciliation),
and per-merchant encrypted credentials. Each stage landed with its
schema, implementation, tests, and documentation; claims in this README
are limited to what those stages actually verified.
