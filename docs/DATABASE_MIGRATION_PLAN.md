# Database migration plan (Phase 3.1A — proposed)

**Do not run these migrations in 3.1A.** Development DB must not be wiped.

## Implemented today (do not break)

Phases 0–3 tables per `docs/DATABASE.md` (identity, masters, trips, diesel, expenses, odometer, idempotency).

## Phase 3.1B — operational extensions (proposed)

| Table | Purpose |
|-------|---------|
| `trip_loads` | party, material, qty, unit, freight_basis, rate, freight_amount, payment_status, sequence |
| `trip_stops` | ordered stop locations / type load\|unload |
| Optional columns on `trips` | `accounting_date`, `contribution_amount` (cached), `legacy_freight_mode` |
| Columns on diesel/expenses | `trip_load_id` nullable; `allocation_scope` |
| `partners.partner_type` | individual\|organization\|joint |
| `vehicle_groups` / `vehicle_group_members` | effective-dated |
| `entity_identity_maps` | import reconciliation (registration variants) |

### Backfill strategy

```sql
-- Conceptual
INSERT INTO trip_loads (... freight_amount, party_id, ...)
SELECT id AS trip_id, party_id, freight_amount, ...
FROM trips WHERE deleted_at IS NULL
AND NOT EXISTS (load for trip);
```

- Set `trips.freight_amount` maintained as `SUM(loads.freight_amount)` via service.
- Soft-delete loads with trip.
- Unique `(company_id, trip_id, sequence)`.

### Rollback

- Feature flag `trip_loads_enabled`; if disabled, API uses legacy fields.
- Dropping load tables only after dual-read period — not before mobile clients upgraded.

## Phase 4A — accounting foundation

| Table | Purpose |
|-------|---------|
| `gl_accounts` | COA |
| `journal_entries` / `journal_lines` | Double-entry |
| `accounting_periods` | open/locked |
| Unique source index | prevent double post |

## Phase 4B — ledgers & payments

`party_ledger_docs`, `party_payments`, `payment_allocations`, `pump_ledger_docs`, `pump_payments`, cash/bank accounts.

## Phase 4C — capital & acquisition

`partner_capital_accounts`, `capital_transactions`, `vehicle_acquisitions`.

## Phase 4D — distribution

`distribution_schemes`, `distribution_stages`, `distribution_beneficiaries`, `distribution_runs`, `distribution_lines`.

## Phase 4E — loans / FASTag / driver accounting

`vehicle_loans`, `loan_installments`, `fastag_accounts`, `fastag_transactions`, `driver_salary_runs`, `driver_advance_accounts`.

## Phase 4F — close & reports

Snapshots JSON on periods; report cache tables optional.

## Phase 4G — import

`import_batches`, `import_workbooks`, `import_rows`, `import_cells`, `import_mappings`, `import_issues`.

## Constraints

- InnoDB, utf8mb4, `company_id` on all tenant tables.
- Money `DECIMAL(14,2)`; quantities documented precision.
- No destructive migrate:fresh on `transportpro` without approval.
- Test migrations only against `transportpro_testing`.
