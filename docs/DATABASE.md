# TransportPro — Database design

Engine: **InnoDB**, charset **utf8mb4**, collation **utf8mb4_unicode_ci**.  
Money: `DECIMAL(14,2)` unless noted. Percents: `DECIMAL(5,2)` with sum-to-100 validation in app.  
Timestamps: UTC `timestamps` + `softDeletes` where retained. Business `date` columns are company-local calendar dates.

## ERD (logical)

```mermaid
erDiagram
  users ||--o{ company_memberships : has
  companies ||--o{ company_memberships : has
  companies ||--o{ vehicles : owns
  companies ||--o{ parties : has
  companies ||--o{ fuel_pumps : has
  companies ||--o{ partners : has
  vehicles ||--o{ vehicle_partners : shares
  partners ||--o{ vehicle_partners : holds
  vehicles ||--o{ trips : runs
  parties ||--o{ trips : bills
  trips ||--o{ diesel_entries : consumes
  trips ||--o{ trip_expenses : incurs
  trips ||--o{ trip_status_histories : tracks
  trips ||--o{ trip_advances : advances
  vehicles ||--o{ vehicle_expenses : incurs
  vehicles ||--o{ vehicle_odometer_logs : meters
  fuel_pumps ||--o{ diesel_entries : supplies
  parties ||--o{ party_ledger_entries : ar
  fuel_pumps ||--o{ pump_ledger_entries : ap
  companies ||--o{ accounting_periods : closes
  companies ||--o{ idempotency_keys : retries
```

## Platform (SaaS) tables

| Table | Status | Purpose |
|-------|--------|---------|
| `users.is_platform_admin` / `platform_role` | **Phase 1** | Platform operators (distinct from tenant roles) |
| `users.mfa_*` | **Phase 1** | Platform admin TOTP MFA |
| `saas_feature_catalog` | **Phase 6** | Feature codes + availability |
| `saas_plans` / `saas_plan_versions` | **Phase 6** | Versioned pricing/limits/features |
| `saas_subscriptions` (+ events) | **Phase 6** | Company subscription lifecycle. `is_complimentary` and `complimentary_reason` (migration `2026_12_07_000000`, applied to local `transportpro` 7 December 2026) mark free access; lifetime = complimentary with `current_period_end` null |
| `saas_invoices` / lines / payment attempts / provider events | **Phase 6** | Platform billing |
| `saas_usage_locks` | **Phase 6** | Quota concurrency locks |
| `platform_notifications` / `platform_notification_reads` | **Phase 6** | In-app platform alerts and per-user read state |
| `support_tickets` / `support_ticket_messages` | **Phase 6** | Company support tickets and replies |
| `gps_tracking_consents` | **Phase 6.1** | Informed location consent |
| `gps_tracking_sessions` | **Phase 6.1** | Tracking session lifecycle |
| `gps_location_points` | **Phase 6.1** | Historical GPS points (client UUID) |
| `gps_vehicle_latest_locations` | **Phase 6.1** | Latest accepted vehicle location |
| `gps_tracking_events` | **Phase 6.1** | Session/consent events |
| `fastag_providers` | **Phase 6.2A** | Provider catalog |
| `fastag_connections` | **Phase 6.2A/B** | Optional encrypted connections + sync cursor/lock |
| `fastag_vehicle_mappings` | **Phase 6.2A** | Effective-dated vehicle/tag/account maps |
| `fastag_sync_runs` | **Phase 6.2A/B** | Sync/retrieve run audit + staged counts |
| `fastag_reconciliation_links` | **Phase 6.2A/B** | Reconciliation evidence links |
| `fastag_statement_mapping_profiles` | **Phase 6.2B** | Versioned column maps |
| `fastag_statement_imports` | **Phase 6.2B** | Statement upload batches |
| `fastag_staged_transactions` | **Phase 6.2B** | Staged import/API rows (pre-journal) |
| `fastag_reconciliation_allocations` | **Phase 6.2B** | Many-to-one aggregate allocations |
| `vehicle_mileage_settings` | **Phase 6.3** | Per-vehicle preferred method / thresholds |
| `trip_fuel_readings` | **Phase 6.3** | Opening/closing tank evidence |
| `fuel_tank_movements` | **Phase 6.3** | Transfer/drain non-driving movements |
| `trip_mileage_snapshots` | **Phase 6.3** | Versioned mileage calculation results |
| `vehicle_mileage_warnings` | **Phase 6.3** | Low-mileage warnings (verified only) |
| `support_tickets` | Planned | Platform support |
| `system_settings` | Planned | Global config |

## Identity & tenancy — Phase 1 implemented

| Table | Purpose |
|-------|---------|
| `users` | Global identity; nullable email; unique mobile; locale; theme; platform flags; MFA |
| `companies` | Tenant root (`uuid`, `code`, status, timezone, currency) |
| `company_memberships` | user↔company with role `owner` / `office_staff` / `driver` |
| `permissions` / `role_permissions` | Permission catalog + role map |
| `company_settings` | Tenant key/value JSON (`BelongsToCompany`, fail closed) |
| `personal_access_tokens` | Sanctum tokens + device metadata |
| `login_password_reset_tokens` | Reset by email or mobile identifier |
| `audit_events` | Actor, company, action, subject, meta, IP, UA |
| `company_branches` | Soft-deletable branches (`code` unique per company); head-office flag |
| `companies.logo_path` | Private disk path; not publicly served |
| `companies.suspended_*` | Suspension timestamp, reason, actor |

### Naming deviations (ADR-012 / ADR-013)

- `company_memberships` instead of `company_users`.
- Tenant roles live on memberships; permissions via `permissions` + `role_permissions` (not Spatie `roles` / `model_has_*`).
- Preferences stored on `users` (`locale`, `preferred_theme`) instead of a separate `user_preferences` table.
- SaaS `saas_*` tables implemented in Phase 6; `companies.subscription_enforcement` gates enforcement. Company lifecycle `status` remains Phase 1.

## Master data — Phase 2 implemented

| Table | Notes |
|-------|-------|
| `attachments` | Private polymorphic files; tenant paths; uuid |
| `vehicle_types` | Company-scoped type catalog |
| `vehicles` | Registration (normalized unique), type, capacity, owned/rented, odometer, insurance/fitness/permit/PUC metadata, status |
| `vehicle_documents` | Typed docs + expiry + replacement history (`is_current`) |
| `drivers` | Links optional `user_id` / `membership_id`; licence; salary baseline; employment status |
| `driver_documents` | Typed docs + expiry + replacement history |
| `driver_vehicle_assignments` | Effective dating; open row = `assigned_to` null |
| `parties` | Contact/billing/GSTIN; opening_balance + type receivable/payable (ledger post Phase 4) |
| `fuel_pumps` | Credit account fields; `current_diesel_rate` denormalized from latest rate |
| `fuel_pump_rates` | Immutable history; unique `(fuel_pump_id, effective_at)` |
| `partners` | Partner master |
| `vehicle_partners` | Share % + share_type profit\|ownership; status active\|draft\|ended; active profit must total 100% |
| `expense_categories` | System + custom; classification trip\|vehicle_fixed\|office\|other |
| `locations` | Optional coordinates (never invented) |
| `routes` | Origin/destination locations; optional estimated distance |
| `materials` | Name + unit |

- `partners.membership_id` (2026_12_09_110000): nullable, unique, FK to `company_memberships` (null on delete). The owner login of that partner (ADR-086).

## Operations — Phase 3 implemented

| Table | Notes |
|-------|-------|
| `trips` | Status machine (`draft/assigned/in_progress/completed/verified/cancelled`); master snapshots; freight; odometer start/end; material qty/unit; loading/unloading; payment_method; client_uuid; soft deletes |
| `trip_status_histories` | from/to status, reason, actor, created_at |
| `trip_advances` | amount (string money), payment_mode, advance_date |
| `diesel_entries` | litres, rate snapshot, server amount, `entry_basis` (litres or bill amount; ADR-082), odometer, full_tank, cash/credit, verify; **no** pump ledger posts |
| `trip_expenses` | category, amount, notes, receipt |
| `vehicle_expenses` | vehicle-scoped non-trip expenses |
| `vehicle_odometer_logs` | chronological readings; `previous_reading` preserved on corrections (ADR-018) |
| `idempotency_keys` | unique `(company_id, user_id, key)`; request hash + cached response |
| `attachments` | extended with `attachable` morph + `purpose` |

## Accounting / ops extensions — **PROPOSED only** (not migrated)

> Not live schema. Details: `DATABASE_MIGRATION_PLAN.md`.

### Phase 3.1B (implemented / implementing)

| Table / change | Notes |
|----------------|-------|
| `trip_loads` | Freight movements under one parent trip (ADR-034); origin/destination; `estimated_weight`; `freight_amount_is_set`; `is_empty_travel`; loading/unloading dates |
| `trip_stops` | Ordered load/unload stops |
| diesel/expense `trip_load_id`, `allocation_scope` | Shared trip costs once; optional load ref = traceability only |
| `trip_expenses.expense_name` / `expense_description` | Other / roadside garage entry modes |
| `partners.partner_type` | individual \| organization \| joint |
| `vehicle_groups` / `vehicle_group_members` | Effective-dated |
| `entity_identity_maps` | Registration/partner reconciliation |
| `drivers.compensation_type` | salaried_driver \| daily_rate_driver |
| `driver_compensation_rates` | Effective-dated company/driver rates; `max_selectable_days` nullable (no business 7-day cap — ADR-037); seed wages ₹1400 |
| `driver_compensation_entries` | Operational capture + rate/days snapshots; journals in 4E |
| `driver_advance_settlements` (+ events) | સિલક operational settlement; journals in 4E |

### Phase 4A (implemented)

| Table | Notes |
|-------|-------|
| `accounts` | Company COA; system + custom. `cash_kind` (nullable: cash, petty_cash, bank) marks ledgers a payment account may use; migration `2026_12_04_110000` sets it for system codes 1000 and 1010 only; a company asset ledger can be marked once through the API (ADR-068) |
| `journal_entries` / `journal_entry_lines` | Double-entry; restrict delete |
| `accounting_periods` | Monthly open/soft_closed/locked |
| `payment_accounts` | Cash/bank linked to GL |
| `financial_source_postings` | Source idempotency unique key. A `cancelled` row has no journal and keeps its key from ever posting (ADR-057) |

### Phase 4B (implemented)

| Table | Notes |
|-------|-------|
| `receivables` | Load-wise AR; source unique; journals are SoT |
| `payables` | Diesel credit/cash/opening; `affects_payable` for credit only |
| `party_receipts` | Receipts + advances (2300 unallocated) |
| `pump_payments` | Payments; never second diesel expense |
| `payment_allocations` | Receipt↔receivable / payment↔payable lines |
| `payment_account_transfers` | Cash↔bank balanced journals, one per transfer. Unique `(company_id, client_uuid)`; rows from before ADR-055 keep NULL |

### Phase 4C (implemented)

| Table | Notes |
|-------|-------|
| `partner_capital_accounts` | Equity capital per partner (± vehicle scope) |
| `capital_transactions` | Opening/contribution/withdrawal/adjustment + journals |
| `partner_current_accounts` | Liability current — distinct from capital (ADR-032) |
| `partner_current_transactions` | Credit/debit/payment; GL 2400 |
| `vehicle_acquisitions` | Investment basis capture; capitalization blocked (ADR-025/DR-A11) |

### Phase 4D (implemented)

| Table | Notes |
|-------|-------|
| `distribution_schemes` | Vehicle or vehicle_group target |
| `distribution_scheme_versions` | Effective-dated; draft/active/superseded |
| `distribution_stages` | Ordered stages; basis + method |
| `distribution_stage_members` | Partner % or equal-split members |
| `distribution_runs` | Calculated snapshots; posting blocked |
| `distribution_run_items` | Per-stage line items |

### Phase 4E (implemented)

| Table | Notes |
|-------|-------|
| `vehicle_loans`, `loan_installments`, `loan_payments` | EMI; pending breakdown allowed |
| `fastag_accounts`, `fastag_transactions` | Recharge ≠ toll |
| `driver_salary_history`, `driver_salary_records`, `driver_salary_payments` | Accrual ≠ payment |
| `vehicle_fixed_expenses` | Operating fixed costs |
| Extensions on compensation entries, trip advances, settlements, trip expenses | Journal FKs / posting_status |

### Phase 4F (implemented)

| Table | Notes |
|-------|-------|
| `monthly_closings` | Company period closing workflow; final close blocked while DR-A16 open |
| `monthly_closing_checks` | Readiness issue rows |
| `financial_report_snapshots` | Draft/preview/final payloads; immutable when finalized |
| `report_exports` | Private XLSX/PDF metadata + storage path |

### Phase 4G.1 (implemented)

| Table | Notes |
|-------|-------|
| `cash_credit_facilities` | Limit, opening/outstanding utilized; vehicle or group association |
| `cash_credit_transactions` | drawdown / principal_repayment / interest_*; journal-linked |
| `online_toll_payments` | direct_online / liability_settlement; duplicate index |
| `vehicle_fixed_expenses` | +payment_date, entry_source, submitted/approved |
| `import_batches` | +operational_committed_* |
| COA | `2510` CC liability, `5310` CC interest |

### Phase 4G (implemented)

| Table | Notes |
|-------|-------|
| `import_batches` | Company-scoped staging run; financial apply blocked |
| `import_workbooks` | Private storage metadata + content hash |
| `import_sheets` | Sheet profiles/headers |
| `import_rows` / `import_cells` | Raw + normalized values; formula/cached |
| `import_mappings` | Explicit entity identity maps (no silent merge) |
| `import_issues` | Validation blockers/warnings |
| `import_posting_plans` | Dry-run plans; journals blocked |

## Phase 5 — Offline sync

| Table | Purpose |
|-------|---------|
| `sync_devices` | Per user/company device registration + revoke |
| `sync_entity_maps` | Client entity UUID → server id + version |
| `sync_operations` | Operation UUID + payload hash + result (tenant unique) |
| `sync_change_log` | Durable ordered change feed; cursor = `id` |
| `sync_conflicts` | Conflict codes + supported resolutions |
| `sync_attachment_uploads` | Client attachment UUID + checksum → private attachment |

## Platform invitations (C3.2)

`platform_invitations` is platform data without `company_id`: name, email, `open_email` (unique, set only while open), `platform_role`, `token_hash` (unique SHA-256; the token is never stored), inviter, `expires_at`, `last_sent_at`, accepted and revoked timestamps with the related users. Rows are not deleted. Session listing and revocation use the `sessions` table and need `SESSION_DRIVER=database`. Migration `2026_11_28_180000_c32_platform_invitations` (ADR-059).

## Platform MFA recovery (C3.3)

`users.mfa_pending_secret` (encrypted) holds an authenticator that is not yet confirmed. `platform_recovery_codes`: `user_id` (cascade), `code_hash` (SHA-256), `used_at`, `created_at`, unique per user and hash. Platform data without `company_id`. Migration `2026_11_28_200000_c33_platform_mfa_recovery` (ADR-062).

## Opening balances

Authorized ledger entries (typed `opening_balance`), **not** editable arbitrary totals on masters.

## Indexes & constraints (principles)

- Unique `(company_id, …)` for natural keys (vehicle number, party name rules as decided).
- Composite FKs / app-level checks ensuring child `company_id` matches parent.
- Partial unique indexes where soft deletes require them (MySQL 8 functional/unique strategies documented per table in Phase 2).

## Physical state (through Phase 3)

Migrated on `transportpro` and `transportpro_testing` (InnoDB):

Foundation: `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`, `migrations`.

Phase 1: `companies` (incl. logo/suspension columns), `company_settings`, `company_memberships`, `company_branches`, `permissions`, `role_permissions`, `audit_events`, `login_password_reset_tokens`, plus user/token column extensions.

Phase 2: `attachments`, `vehicle_types`, `locations`, `vehicles`, `drivers`, `driver_vehicle_assignments`, `parties`, `fuel_pumps`, `fuel_pump_rates`, `partners`, `vehicle_partners`, `expense_categories`, `routes`, `materials`, `vehicle_documents`, `driver_documents`.

Phase 3: `trips`, `trip_status_histories`, `trip_advances`, `diesel_entries`, `trip_expenses`, `vehicle_expenses`, `vehicle_odometer_logs`, `idempotency_keys`; `attachments.attachable_*` + `purpose`; follow-up `2026_11_24_211000_phase3_trip_field_extensions` adds `client_uuid` + trip detail columns.

## Migration status on the development database (6 December 2026)

`php artisan migrate:status` on local `transportpro` (127.0.0.1:3306) shows no pending migration. The two `2026_12_03_1000xx`/`1100xx` migrations had already run (batch 7). The other three ran on 6 December 2026 (batch 8), with owner approval, after a verified dump in `backend/storage/app/backups/` (git-ignored). Row counts of the existing tables were unchanged apart from `migrations`; `CHECK TABLE` and a foreign-key orphan scan of all 144 tables were clean.

Another environment must apply them in this order, after a backup and `php artisan migrate:status`, shipping the matching API and a new mobile build together.

| Migration | Change | Existing data |
|---|---|---|
| `2026_12_03_100000_trip_expense_approval` | `trip_expenses`: approval status, approver, time, rejection reason, index | Rows become `approved` |
| `2026_12_03_110000_advance_return_journals` | Settlement events: journal and payment account; settlements: `posting_revision` | Nullable / 0 |
| `2026_12_03_120000_terms_due_dates_and_fastag_balance_checks` | `payables.due_date`; table `fastag_balance_checks` | No due date backfilled |
| `2026_12_04_100000_driver_salary_advances` | `advance_allocated_amount`; tables `driver_salary_advances`, `driver_salary_advance_allocations` | 0 |
| `2026_12_04_110000_account_cash_kind` | `accounts.cash_kind` | Only system codes 1000 (cash) and 1010 (bank) are set |

Rolling back drops the new columns and tables with their data.

## Migration `2026_12_08_100000` (PIN sign-in)

Additive: `company_memberships.pin_hash`, `pin_set_at`, `pin_set_by`; `personal_access_tokens.company_id`; new `pin_login_attempts` (hashed mobile key, failures, lock time). Applied to `transportpro`.

## Migrations `2026_12_08_110000` and `120000` (diesel corrections, PIN keys)

Additive. `diesel_entry_corrections`: company, diesel entry, payable, reversed, reversal and new journal ids (reversed unique), before and after JSON, reason, created by. `company_memberships.pin_key_id`; `pin_known_devices` (user, hashed device key, last success; unique per user and device). Applied to `transportpro`.

## Migration `2026_12_08_130000` (unified PIN sign-in)

Additive. `users.pin_hash`, `pin_key_id`, `pin_set_at` (owner PIN). `company_memberships.pin_length` (existing PINs marked 4), `login_disabled_at`, `pin_migrated_at`. `pin_known_devices.verified_at`. New `account_tokens` (user, purpose, SHA-256 or HMAC of the link or code, email, device key, tries, expiry, used). Applied to `transportpro`.

## Temporary PINs (9 December 2026, `2026_12_09_100000`)

Additive. `pin_temporary_credentials` (user, membership, peppered PIN hash and key id, expiry, used, ended, opened token, wrong tries, issuer, via panel or cli, reason). `personal_access_tokens.pin_change_required` (default false). Applied to `transportpro`.
