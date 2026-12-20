# Multi-Tenant E-Commerce

This branch is the clean-rebuild track for the application. It is intentionally
separate from the existing development line.

## Rebuild status

The branch was created from the existing application as a safe starting point.
It is **not yet a clean implementation**: legacy routes, models, and migrations
still exist and must be replaced or reconciled in deliberate stages.

The rebuild follows the architecture contract in
[docs/architecture/FOUNDATION.md](docs/architecture/FOUNDATION.md).

## Non-negotiable boundaries

- Platform and merchant identities live in `users`.
- Storefront customers live in `customers` and authenticate through a separate
  customer guard.
- A customer is never a platform user or a team member and never receives
  `current_team_id`.
- Customer identity is store-scoped: the same email may exist in multiple
  stores.
- Orders and carts belong to a store and, for authenticated checkout, to that
  store's customer.
- Existing production data must be preserved. Legacy data conversion is an
  explicit, auditable migration process, never a login-time fallback.

## Delivery rule

Each stage must include its schema, implementation, automated tests, and a
clear migration/rollback story before the next stage begins. No claim of
runtime verification is made until the application has actually been run
against a disposable test database.

## Local install (verified 2026-12-19)

Requires PHP 8.4.1+ (`composer.json` requires `^8.4.1`, matching the
committed lockfile), MariaDB, and Node.js.

```bash
composer install
npm install
cp .env.example .env   # set DB_* to a MariaDB database you created
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work # second terminal
```

Seeded demo storefront: `http://nuvora-1.localhost:8000/`. Without Midtrans
sandbox credentials and a RajaOngkir API key in `.env`, checkout stops
honestly at shipping-rate calculation and the merchant dashboard warns that
setup is incomplete. The full end-to-end sandbox scenario was executed and
verified on 2026-12-20 (live RajaOngkir rate, Midtrans Snap sandbox
payment confirmed via reconciliation, manual shipment record, customer
tracking, delivered); the webhook HTTP path and courier booking/tracking
APIs remain unproven. Per-merchant encrypted credentials with an
explicit platform fallback landed in stage 5 (dummy-key/HTTP-fake
verified only; no real merchant account has been exercised). Details, demo accounts, required configuration, and
the localhost webhook options are documented in
[docs/demo-sandbox.md](docs/demo-sandbox.md).
