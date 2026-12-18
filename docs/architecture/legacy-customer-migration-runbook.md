# Legacy Storefront Customer Mapping Runbook

This procedure is a data migration, not a normal application deployment. Do
not run it against production until a restorable database backup exists and
the dry-run output has been reviewed.

## 1. Preconditions

- Confirm that the application release contains the current
  \`customers:migrate-legacy\` command.
- Confirm that the \`customers\`, \`orders\`, \`carts\`, \`team_members\`, and
  \`platform_admins\` tables exist.
- Schedule a maintenance window. Prevent storefront checkout and legacy
  account writes while the mapping is applied.
- Take a full database backup and verify that it can be restored.

## 2. Dry run

Run:

\`\`\`bash
php artisan customers:migrate-legacy
\`\`\`

The command does not write to the database by default. Review:

- eligible customer/store mappings;
- email conflicts requiring manual review;
- platform or merchant identities excluded from automatic mapping;
- orders still missing \`customer_id\`;
- orphaned orders with neither \`customer_id\` nor \`user_id\`.

A legacy user can map to one customer per store. The same user may therefore
produce multiple customer records when their orders span multiple stores.
The command does not infer ownership from an order's snapshot email.

## 3. Apply safe mappings

Only after the dry-run report is understood and the backup is verified, run:

\`\`\`bash
php artisan customers:migrate-legacy --apply
\`\`\`

Each user/store mapping is applied in its own database transaction. Safe
mappings may complete even when other records remain unresolved. An exit
code of 1 means one or more orders still lack \`customer_id\`; inspect the
report and resolve those records manually before continuing.

The command preserves source \`users\` rows, team memberships, platform-admin
records, and legacy \`user_id\` references on orders and carts. It does not
delete or merge identities.

## 4. Verification

Re-run the dry-run command and compare the remaining counts. Verify order
counts, totals, payment transaction counts, and timestamps before and after
the mapping. Investigate every remaining conflict or orphaned order.

Do not make \`orders.customer_id\` non-null or remove the legacy \`user_id\`
columns until all unresolved orders have been reviewed, the data has been
reconciled, and a separate forward-only schema migration has been tested
against a restored copy of production data.

## 5. Rollback

The command intentionally has no automatic reverse operation because a
customer identity may have become active after mapping. If a mapping must be
reversed, restore the verified backup or prepare a separately reviewed
reconciliation that preserves customer activity and order references.
