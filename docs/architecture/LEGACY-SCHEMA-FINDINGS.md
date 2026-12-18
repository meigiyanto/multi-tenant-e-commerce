# Legacy Schema Findings for the Rebuild

This inventory records concrete conflicts found in the current branch. It is
not an endorsement of the legacy design.

## Confirmed from migration source

| Area | Current schema | Rebuild requirement |
|---|---|---|
| Stores | `stores.team_id` is required | Keep store ownership with the merchant/team; do not attach customers to teams |
| Customers | A later additive migration creates `customers`, then adds composite ownership foreign keys to existing carts and orders | Keep `UNIQUE(store_id, email)` and `UNIQUE(store_id, id)`; do not reorder already-recorded migrations |
| Carts | `carts.user_id` nullable plus `session_id`; later `customer_id` nullable | A cart is always store-scoped. Before login it is session-bound; after login it may be linked to a same-store customer. Guest checkout remains disabled. |
| Orders | `orders.user_id` nullable; later `customer_id` nullable; customer details are also snapshotted | New checkout orders must reference a same-store `customer_id`. Existing null `customer_id` rows remain transitional until safely mapped; preserve their `user_id` reference and customer snapshots. |
| Auth | Separate customer guard/provider already exists in config | Preserve the separation, then remove any runtime legacy-user fallback |

## Migration ordering and final schema

The customer migration is timestamped after cart and order table creation.
This is intentional in the current additive migration history: it creates the
`customers` table first, then adds the composite customer foreign keys to
`orders` and `carts`. The final foreign-key dependency is valid. Do not
rename or reorder migrations that may already be recorded in a database;
use forward-only migrations for subsequent schema changes.

The final schema must preserve these distinctions:

- A cart always belongs to a store. Before login, it is identified by
  `(store_id, session_id)`; `customer_id` may be null until a customer logs
  in. This is a pre-authentication cart, not guest checkout.
- Once linked, a cart's customer must belong to the same store through the
  composite foreign key.
- Every newly created order must have a same-store `customer_id`. The
  current checkout service already supplies it and sets `user_id` to null.
- Historical orders with null `customer_id` are transitional legacy rows.
  Do not make the column non-null until the mapping report has zero unresolved
  rows and the change has been tested against a copy of the production data.
- Keep legacy `user_id` columns and values until customer mapping has been
  reconciled. Retire them only in a later, separately reviewed migration.

The customer table must retain both `UNIQUE(store_id, email)` and
`UNIQUE(store_id, id)`. The composite ownership foreign keys must remain
present for customer references on orders and carts.

## Legacy conversion is a separate concern

These clean-schema changes must not be applied as destructive alterations to
an existing production database. Existing `user_id` foreign keys and rows
must remain intact in the legacy database while a separate import process:

1. identifies eligible customer identities per store;
2. excludes platform and merchant identities;
3. writes a deterministic legacy-user/store to customer mapping;
4. backfills customer ownership in imported orders and carts;
5. reconciles record counts, amounts, and references;
6. reports unresolved cases for manual review.

Only a verified import into the new schema can be considered complete. The
`customers:migrate-legacy` command now defaults to a dry-run, reports
blocked platform/merchant identities, email conflicts, and unresolved or
orphaned orders, and preserves source `user_id` references when applying
safe mappings. Its output is not evidence that a production conversion has
run. The database must be backed up and the report reviewed before
`--apply` is used.
