# TransportPro — Architecture

## Style

**Modular monolith** Laravel REST API. One deployable backend; clear domain boundaries; shared MySQL with row-level tenancy.

```
Clients                    API                         Data
---------                  ---                         ----
Super Admin (SPA)  ──►  /api/v1  (Sanctum cookie)  ──►  MySQL InnoDB
Mobile (Expo)      ──►  /api/v1  (Sanctum bearer)  ──►  Private storage
                       Queues / Scheduler                 (receipts, docs)
```

## Tenancy model

- **Shared database, shared schema**, tenant key = `company_id`.
- Platform tables (plans, SaaS invoices, platform admins) have **no** tenant operational coupling beyond aggregates.
- Users are global identities; **memberships** bind users ↔ companies with tenant roles/permissions.
- `TenantContext` (scoped service) holds active `company_id` after membership verification.
- `BelongsToCompany` global scope **fails closed** (zero rows) when context missing.
- Queue jobs must `TenantContext::clear()` / re-bind per job.

## Auth

| Client | Mechanism |
|--------|-----------|
| Super Admin | Sanctum stateful session, HttpOnly cookie, CSRF on first-party domains |
| Mobile | Sanctum personal access tokens, device-bound, revocable |
| Platform admin | MFA required (Phase 1+) |

## Domain map

### Implemented (Phases 0–3)

```
app/Domain/
  Tenancy/   companies, memberships, roles, settings, audit, TenantContext
  Fleet/     vehicles, drivers, partners, vehicle_partners, expenses masters
  Parties/   parties (+ opening balance fields; no ledger posts)
  Fuel/      pumps, rates, diesel_entries, mileage
  Trips/     parent round trips + trip_loads (freight movements), stops, advances, expenses, contribution/report builders
  Accounting/ COA, journals, periods, payment accounts, source postings (Phase 4A–4G.1)
  Sync/      offline devices, operations, change log, conflicts, attachments (Phase 5)
  SaaS/      plans, subscriptions, entitlements, invoices, test payments (Phase 6)
  Platform/  company lifecycle helpers
  Shared/    Money (BCMath), ApiResponse, attachments, idempotency
```

### Round-trip model (ADR-034)

- **Parent** `trips` = one vehicle + driver + lifecycle + shared costs.
- **Children** `trip_loads` = ordered freight movements (any count); empty travel allowed with zero freight.
- Shared diesel/expenses/compensation/advances stay trip-scoped once; Excel report contract groups freight rows under the parent (`RoundTripReportBuilder`). Binary Excel export remains Phase 4F+.

### Accounting / distribution status

- Phase **4A–4C** implemented (COA, journals, ledgers, capital/current, acquisition capture).
- Phase **4D** distribution **calculation engine** (schemes/runs/snapshots) — see `PHASE_4D_IMPLEMENTATION_PLAN.md`.
- Phase **4E** FASTag manual ledger + Phase **6.2A/6.2B** multi-bank + statement/sync/reconcile; Phase **6.3** parent-trip fuel mileage (odometer authoritative; no consumption journals).
- Distribution **journal posting**, live bank FASTag APIs (optional **6.2C**), month close remain later phases.

See `ACCOUNTING_ARCHITECTURE.md`, `FASTAG_PROVIDER_ARCHITECTURE.md`, `DATABASE_MIGRATION_PLAN.md`.

## API conventions

- Base: `/api/v1`
- Envelope: `{ "success": true, "data": {}, "meta": {} }` or error `{ "success": false, "error": { "code", "message", "details?" } }`
- Validation errors: Laravel 422 structure + stable machine codes where documented
- Money: JSON strings `"101500.00"`
- Locales via `Accept-Language`: `en`, `hi`, `gu`
- Pagination: consistent cursor/page meta (finalized Phase 1)
- Idempotency-Key header for retryable writes (Phase 3+)

## Financial integrity

- All postings in DB transactions; row locks where concurrency matters.
- Posted documents immutable; corrections via reversal/adjustment entries.
- Month lock blocks mutations; reopen is audited.
- Reports and exports generated server-side.
- Phase 3 profit preview is operational only (no partner distribution). Phase 4D calculates partner distributions without posting journals until CA policies close.
- Money uses BCMath (ADR-035 / T-04).
- Never double-count trip vs load freight; vehicle vs group distributions; purchase vs payment pairs — `FINANCIAL_POSTING_RULES.md`.

## Storage & jobs

- Private disk for receipts/documents; authorized download URLs only.
- Database queue for local; Redis optional later.
- Tenant-aware cache key prefixes including `company_id`.

## Frontend boundaries

- Super Admin: platform SaaS screens only by default; no silent tenant book edits.
- Mobile: role-specific UX; field restrictions enforced by API.
- **Primary design kits:** `TransportPro_Mobile_UI_V2_1/` and `TransportPro_Super_Admin_UI_V2_1/` (see `DESIGN_SYSTEM_V2_1.md`). Older kits are historical.
- Design tokens shared; kits remain read-only references. Build real components — never screenshots as UI.
- Offline sync API (Phase 5) is server-side only; mobile SQLite is prompt 02 (`MOBILE_SQLITE_HANDOFF.md`).
- SaaS subscriptions (Phase 6) enforce entitlements/quotas; live gateway disabled. GPS is Phase 6.1 proposal only.

## Local Windows notes

- WAMP MySQL 8.4 may default to **MyISAM** — Laravel connection forces `InnoDB`.
- Emulator → API: Android `10.0.2.2`; physical device uses LAN IP + HTTPS in production.
