# Sandbox demo runbook (end-to-end)

Goal: prove one complete order chain on a local install — seeded catalog →
customer checkout with a live RajaOngkir rate → Midtrans **sandbox** payment →
order `processing` → merchant records a manual shipment → customer tracking →
`delivered`.

Status of this runbook: the local setup, seeding, storefront, merchant
dashboard warnings, and checkout behavior **without** API keys were verified
on 2026-12-19. The full chain **with** the owner's Midtrans sandbox
credentials and RajaOngkir API key was executed and verified on 2026-12-20
(see “Verified with sandbox credentials”). The payment landed through the
reconciliation command; the Midtrans webhook HTTP path itself was **not**
exercised (no public tunnel was used), and shipment/delivery remain manual
merchant declarations, not courier API events.

## Prerequisites

- PHP **8.4.1+** for `composer install` from the committed lockfile
  (`composer.json` requires `^8.4.1`, aligned with the locked packages on
  2026-12-20). Verified with PHP 8.4.8.
- MariaDB (verified with 10.11) — the app and its test suite target MariaDB,
  not SQLite.
- Node.js (verified with v24) and npm.
- A Midtrans **sandbox** merchant account and a RajaOngkir (Komerce) account
  with API access. Fonnte is optional (WhatsApp notifications only).

## Install (verified locally)

```bash
git clone https://github.com/meigiyanto/multi-tenant-e-commerce.git
cd multi-tenant-e-commerce
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create a dedicated demo database and point `.env` at it:

```sql
CREATE DATABASE laravel_multi_tenant_demo
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```dotenv
APP_URL=http://localhost:8000
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel_multi_tenant_demo
DB_USERNAME=<your-db-user>
DB_PASSWORD=<your-db-password>
STOREFRONT_ROOT_DOMAIN=localhost
STOREFRONT_SCHEME=http
STOREFRONT_PORT=8000
QUEUE_CONNECTION=database
MAIL_MAILER=log
```

Then seed and build:

```bash
php artisan migrate:fresh --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work   # second terminal; notifications are queued jobs
```

Notes from the verified run: seeding takes a few minutes (catalog images are
fetched; a few upstream image URLs return 404 and are skipped with a log
line). Seeded stores start as `draft`; the demo store below was activated
through the normal lifecycle transition, which now requires a shipping
origin — the seeder provides a demo origin (Gambir, Jakarta Pusat,
destination ID 31711).

## Demo accounts (seeded, public demo data)

| Role | URL | Email | Password |
| --- | --- | --- | --- |
| Merchant (Nuvora admin) | `http://127.0.0.1:8000/login` | `admin@nuvora.test` | `DemoStore2026!` |
| Customer (Nuvora) | `http://nuvora-1.localhost:8000/account/login` | `andi.pratama.demo@nuvora.test` | `DemoCustomer2026!` |

- Storefront: `http://nuvora-1.localhost:8000/` (store **Nuvora**, origin
  Gambir, Jakarta Pusat). `*.localhost` must resolve to 127.0.0.1 on your
  machine; most systems do this automatically.
- Merchant store dashboard:
  `http://127.0.0.1:8000/settings/teams/Nuvora/stores/1/dashboard`
  (team slug `Nuvora`, store ID `1` on a fresh seed).
- Scenario product: **Linen Relaxed Blouse** (`linen-relaxed-blouse`,
  Rp 329.000, variant “Ivory / S”, 1,000 g). The seeded customer address is
  in Bandung, Jawa Barat 40123, without a saved courier destination yet —
  the scenario below selects one at checkout, which also saves it back.

## Configuration the owner must fill in

Fill these in `.env` yourself; never commit real keys and never paste them
into chat/issues.

```dotenv
# Midtrans sandbox (Merchant Administration Portal → Settings → Access Keys,
# with the environment switch set to Sandbox)
PAYMENT_GATEWAY=midtrans
PAYMENT_GATEWAYS_ENABLED=midtrans
MIDTRANS_SERVER_KEY=SB-Mid-server-<yours>
MIDTRANS_CLIENT_KEY=SB-Mid-client-<yours>
MIDTRANS_SIGNATURE_SECRET_KEY=<signature secret key from the same page>
MIDTRANS_IS_PRODUCTION=false

# RajaOngkir / Komerce (account dashboard → API key)
SHIPPING_PROVIDER=rajaongkir
RAJAONGKIR_API_KEY=<yours>
RAJAONGKIR_BASE_URL=https://rajaongkir.komerce.id/api/v1
RAJAONGKIR_COURIERS=jne,sicepat,jnt,pos,tiki

# Optional: WhatsApp notifications via Fonnte
FONNTE_TOKEN=<optional>
FONNTE_WEBHOOK_SECRET=<optional>
```

Keep `MIDTRANS_SERVER_KEY` and `MIDTRANS_SIGNATURE_SECRET_KEY` separate: the
notification handler validates `signature_key` with the Signature Secret
Key. RajaOngkir shipping-cost requests always use live rates (its
Sandbox/Live switch does not sandbox cost requests) and consume API quota.

After editing `.env`, restart `php artisan serve` and `queue:work`, and run
`php artisan config:clear` if config was cached. The merchant dashboard
“Store setup incomplete” banner should then disappear.

## The localhost webhook problem

Midtrans sends payment notifications to a public HTTPS URL:

```
POST /payments/midtrans/notification
```

Midtrans cannot reach `localhost`, so on a purely local install the webhook
never arrives. Options, in order of honesty/simplicity for this demo:

1. **Reconciliation command (recommended for the local demo).** The project
   already ships `php artisan payments:reconcile-pending`, which polls the
   Midtrans status API for pending transactions **older than 5 minutes** and
   applies the same terminal-state handling as the webhook. A scheduler
   entry also runs it every five minutes (`php artisan schedule:work`).
   This proves the payment chain without exposing the machine, at the cost
   of not exercising the webhook HTTP path itself.
2. **Temporary public tunnel** (e.g. ngrok/Cloudflare Tunnel) to
   `http://127.0.0.1:8000`, then set the Midtrans dashboard Payment
   Notification URL to `https://<tunnel-host>/payments/midtrans/notification`.
   This exercises the real webhook, but exposes a local dev server publicly
   for the duration — use a throwaway tunnel, sandbox keys only, and shut it
   down afterwards. Storefront subdomains (`nuvora-1.localhost`) do not work
   through a single tunnel hostname; keep browsing/checkout on localhost and
   use the tunnel only for the notification URL.
3. **Midtrans notification simulator** can send test notifications, but it
   still needs a publicly reachable URL, so it does not solve localhost by
   itself.

For a portfolio recording, option 1 plus one tunnel run (option 2) to show
the webhook landing is the strongest honest combination.

## Scenario

### Verified locally (no credentials)

1. Storefront `http://nuvora-1.localhost:8000/` loads (HTTP 200) and the
   product page for `linen-relaxed-blouse` loads.
2. Customer login with the demo account works; adding the blouse (Ivory / S)
   to the cart works.
3. Checkout shows the seeded Bandung address, order summary Rp 329.000, and
   fails honestly at shipping: **“The RajaOngkir API key is not
   configured.”** — a friendly message, no raw error, “Place order” stays
   disabled. No fake rate is invented.
4. Merchant login works; the store dashboard shows the “Store setup
   incomplete” banner naming the missing RajaOngkir and Midtrans keys
   (presence only, never values).

### Verified with sandbox credentials (2026-12-20)

5. Fill in the `.env` values above and restart serve + queue. Confirm the
   dashboard banner is gone.
6. As the customer, open checkout, search the destination for the Bandung
   address (e.g. “Sukamaju, Bandung”), select it, and confirm live courier
   services/rates appear for the 1,000 g parcel from the Gambir origin.
   Expected: the selected destination is verified server-side and saved back
   to the customer address.
7. Place the order. Expected: order created in a pending-payment state,
   stock reserved, Midtrans Snap opens.
8. Pay in Snap with the public Midtrans sandbox test card
   `4811 1111 1111 1114`, any future expiry, CVV `123`, OTP/3DS `112233`
   (see Midtrans “Testing Payment on Sandbox” docs). No real money moves.
9. Confirm payment lands: either the webhook (tunnel option) or, after
   waiting 5 minutes, `php artisan payments:reconcile-pending`. Expected:
   payment transaction `paid`/settled, reserved stock deducted, order moves
   to `processing`, paid-order notifications queued (check `jobs` /
   `notification_deliveries` and the mail log).
10. As the merchant, open the order and use “Ship order”: courier prefilled
    from checkout, enter a tracking number in the courier's format (a real
    resi if you physically ship a parcel; otherwise this step is a manual
    declaration and must be described as such). Expected: a `shipments`
    record is created and the order moves to `shipped` in one transaction.
11. As the customer, open the order tracking page. Expected: courier,
    service, tracking number, shipped timestamp, and a link to the
    courier's official tracking page.
12. As the merchant, mark the order `delivered` with a confirmation note.
    Expected: shipment `delivered_at` is set and the customer tracking page
    reflects it.

Verified run, 2026-12-20 (Asia/Jakarta): order `ORD-20261220-2WIECPZY`,
Linen Relaxed Blouse Ivory/S Rp 329.000, destination SUKAMAJU, CIBEUNYING
KIDUL, BANDUNG, JAWA BARAT, 40121, live RajaOngkir rate JNE REG Rp 18.000
(1,000 g from the Gambir demo origin), total Rp 347.000. The dashboard
setup banner disappeared once the keys were configured. The order was
placed at 18:35 WIB, paid in Midtrans Snap sandbox with the public test
card, and confirmed by `php artisan payments:reconcile-pending` at
18:40 WIB: payment `paid`, order `processing`, stock reservation consumed,
paid-order email sent via the log mailer (WhatsApp delivery failed because
no Fonnte token was configured; Fonnte is optional). The merchant then
recorded a manual JNE shipment (tracking number `JNE202612200001`, a demo
declaration, not a courier-issued AWB) at 18:41 WIB, the customer tracking
page showed courier/service/tracking number/official tracking link, and
the order was marked `delivered` with a confirmation note, reflected on
the customer tracking page. Two earlier attempts the same evening timed
out while creating the Midtrans Snap session (20 s gateway timeout) and
left pending orders; the third attempt succeeded. Screenshots of each step
were recorded during the run.

## What remains

- Exercise the Midtrans webhook HTTP path once through a temporary public
  tunnel; the 2026-12-20 run used reconciliation only.
- Decide the webhook story for any public demo (tunnel vs reconciliation).
- Replace the demo origin (Gambir 31711) with the merchant's real origin
  before taking real orders.
- The pre-existing test failures noted at preparation time (duplicated
  test methods in `StorefrontCartTest` and older failures) were fixed on
  2026-12-20: the full suite passes (331 tests, 1722 assertions) against
  MariaDB with PHP 8.4 whose GD extension has JPEG support (two upload
  tests generate JPEG fixtures). The PHP version mismatch between
  `composer.json` and the lockfile was aligned on 2026-12-20
  (`composer.json` now requires `^8.4.1`).
