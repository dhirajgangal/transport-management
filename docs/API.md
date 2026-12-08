# TransportPro API

## Driver diesel and expense reads

An active linked driver profile is required. The standard and driver-prefixed lists return an empty page for an unlinked driver. Expenses require driver authorship and current parent-trip assignment. Diesel requires driver attribution and a vehicle assignment covering the fill timestamp. Trip-linked diesel also requires matching trip and vehicle authorization. Historical diesel is readable. Creates and edits require current assignment authorization. In-company detail denials return 403. Linked users requesting an ID outside the active company receive 404. [Driver Security Preflight](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

Base URL (local): `http://127.0.0.1:8000/api/v1`  
Contract: `docs/openapi.yaml` (OpenAPI 3.1) — **0.23.10** (platform report exports; see the changelog)  
Changelog: `docs/API_CHANGELOG.md`

## Conventions

### Success / error envelopes

Unchanged from Phase 0. Money amounts serialize as decimal **strings**.

### Idempotency

Create POSTs (`/trips`, `/diesel-entries`, `/trip-expenses`, `/vehicle-expenses`, `/trips/{id}/advances`) accept optional header `Idempotency-Key`. Scoped to company + user. Replay returns stored response; payload mismatch → `409 idempotency_conflict`.

`POST /accounting/payment-account-transfers` accepts the same header and also requires a `client_uuid`. The UUID is unique per company and does not expire: repeating it returns the original transfer, and changed details or another user get `409 idempotency_conflict`. A new UUID is a new transfer with its own journal. Failed requests are not stored. `transfer_date` is `YYYY-MM-DD`; `amount` is an unsigned decimal string with at most 12 integer and 2 decimal digits (ADR-055).

`GET /accounting/payment-account-transfers/{client_uuid}` requires `accounting.manage`, reads within the active company, and posts nothing. It returns the transfer, or `404 transfer_not_found`. Treat only that code as "not posted"; an unknown route also answers 404. A request still in flight can post after a "not found" answer (ADR-056). A cancelled `client_uuid` answers `409 transfer_cancelled`.

`POST /accounting/payment-account-transfers/{client_uuid}/cancel` requires `accounting.manage` and takes no body. It returns `state: cancelled` when no request with that key can ever post, or `state: posted` with the transfer when it already had; both carry `client_uuid`. It is safe to repeat and posts no journal. Afterwards the transfer POST answers `409 transfer_cancelled` (ADR-057).

### Auth schemes

| Client | Mechanism |
|--------|-----------|
| Super Admin (SPA) | Sanctum cookie session + CSRF (`/sanctum/csrf-cookie`) |
| Mobile | `Authorization: Bearer {token}` (device-revocable) |

Login identifier (**ADR-009 / B-06**): **email or mobile**.

### Tenant context

1. Authenticate.
2. `GET /memberships` then `POST /memberships/select` with `company_id` (verified membership).
3. Optional `X-Company-Id` header also accepted **only after membership verification** (never trusted blindly).
4. Tenant routes use middleware `tenant` and fail closed with `403 tenant_context_required`.

### Rate limits

Login / register / password endpoints use Laravel `throttle` (typically 5–10 / minute).

## Endpoint readiness

| Method | Path | Phase | Status |
|--------|------|-------|--------|
| GET | `/health` | 0 | Ready |
| POST | `/auth/register-company` | 1 | **Ready** |
| POST | `/auth/password/forgot` | 1 | **Ready** |
| POST | `/auth/password/reset` | 1 | **Ready** |
| POST | `/auth/platform/login` | 1 | **Ready** |
| POST | `/auth/platform/logout` | 1 | **Ready** |
| GET | `/auth/platform/session` | 1 | **Ready** |
| POST | `/auth/platform/mfa/setup\|confirm\|verify` | 1 | **Ready** |
| POST | `/auth/mobile/login` | 1 | **Ready** |
| POST | `/auth/mobile/logout` | 1 | **Ready** |
| GET/DELETE | `/auth/mobile/devices` | 1 | **Ready** |
| GET | `/me` | 1 | **Ready** |
| PATCH | `/me/preferences` | 1 | **Ready** |
| POST | `/me/password` | 1 | **Ready** |
| GET | `/memberships` | 1 | **Ready** |
| POST | `/memberships/select` | 1 | **Ready** |
| POST | `/memberships/invite` | 1 | **Ready** |
| GET/PATCH | `/company` | 1 | **Ready** |
| GET/POST | `/company/logo` | 1 | **Ready** (private storage) |
| GET/POST/PATCH/DELETE | `/company/branches` | 1 | **Ready** |
| GET/PUT | `/company/settings` | 1 | **Ready** |
| GET | `/company/settings/{key}` | 1 | **Ready** |
| GET/POST | `/platform/companies` | 1 | **Ready** |
| GET | `/platform/companies/{id}` | 1 | **Ready** |
| POST | `/platform/companies/{id}/activate` | 1 | **Ready** |
| POST | `/platform/companies/{id}/suspend` | 1 | **Ready** (revokes member tokens) |
| POST | `/platform/companies/{id}/reactivate` | 1 | **Ready** |
| GET | `/platform/audit-events` | 1 | **Ready** |
| GET | `/platform/audit-events/{auditEvent}` | 8C | **Ready** — secret-like meta redacted |
| GET | `/platform/dashboard` | 8C | **Ready** — stored aggregates, no currency conversion |
| GET | `/platform/company-status-counts` | 8C | **Ready** |
| GET | `/platform/saas/subscriptions` | 8C | **Ready** — current subscription directory |
| GET | `/platform/saas/company-summaries` | 8C | **Ready** |
| GET/POST/PATCH/DELETE | `/vehicles` (+ assign/unassign, assignments, documents, partnerships, restore) | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/vehicle-types` | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/drivers` (+ create-login, documents) | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/parties` | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/fuel-pumps` (+ rates, applicable-rate) | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/partners` | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/expense-categories` | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/locations`, `/routes`, `/materials` | 2 | **Ready** |
| GET | `/masters/dropdowns` | 2 | **Ready** |
| GET | `/documents/expirations` | 2 | **Ready** |
| GET | `/attachments/{id}/download` | 2 | **Ready** |
| GET/POST/PATCH/DELETE | `/trips` (+ assign/start/complete/verify/cancel/status-history/profit-preview/advances) | 3 | **Ready** |
| GET/POST/PATCH/DELETE | `/diesel-entries` (+ verify) | 3 | **Ready** |
| GET/POST/PATCH/DELETE | `/trip-expenses` | 3 | **Ready** |
| GET/POST/PATCH/DELETE | `/vehicle-expenses` | 3 | **Ready** |
| GET/POST | `/vehicles/{id}/odometer-logs` | 3 | **Ready** |
| GET | `/vehicles/{id}/fuel-mileage` | 3 | **Ready** |
| GET | `/dashboard/operations` | 3 | **Ready** |
| GET/POST | `/driver/trips` (+ `{id}`, start/complete), `/driver/diesel-entries`, `/driver/trip-expenses` | 3 | **Ready** |
| POST | `/attachments` | 3 | **Ready** |

### Phase 2 notes

- Money / rates / balances serialize as decimal **strings**.
- Drivers see only assigned vehicles/own profile; salary and commercial opening balances stripped.
- Party/pump opening balances: controlled preview/post in 4B (ADR-017); bulk historical cutover still pending.
- Locations/routes/materials are supporting enhancements (distances/coordinates never invented).

### Phase 3 notes

- Trip lifecycle matrix in `BUSINESS_RULES.md`; overlapping trips allowed pending B-09.
- Diesel amount is server-side `litres × rate`; pump ledgers deferred (ADR-020).
- Profit preview excludes partner distribution; office staff cannot call it.
- Drivers never receive `freight_amount` / profit fields (`FieldVisibility`).

## Phase 4A accounting (Ready)

| Method | Path | Notes |
|--------|------|-------|
| GET/POST | `/accounting/accounts` | COA; drivers forbidden |
| POST | `/accounting/accounts/seed` | Idempotent system COA |
| GET/PATCH/DELETE | `/accounting/accounts/{id}` | No delete if posted lines |
| GET | `/accounting/journal-entries` | List/show only |
| POST | `/accounting/journal-entries/{id}/reverse` | Reason required |
| GET/POST | `/accounting/periods`, `/ensure`, `/{id}/lock` | Period foundation |
| GET/POST | `/accounting/payment-accounts` | Cash/bank config |
| GET | `/accounting/payment-accounts/{id}/statement` | Cash/bank statement |
| POST | `/accounting/payment-account-transfers` | Transfer; no income/expense. `client_uuid` required |
| GET | `/accounting/payment-account-transfers/{client_uuid}` | Whether it posted; read-only; `transfer_not_found` if not, `transfer_cancelled` if cancelled |
| POST | `/accounting/payment-account-transfers/{client_uuid}/cancel` | Make sure it never posts, or report that it has |
| GET | `/accounting/reconciliation` | Synthetic engine check |

No unrestricted journal create. Money arithmetic is BCMath (`docs/ACCOUNTING_PRECISION.md`).

## Phase 4B ledgers & payments (Ready)

| Method | Path | Notes |
|--------|------|-------|
| POST | `/accounting/trip-loads/{id}/recognize` | Explicit freight recognition only |
| POST | `/accounting/trip-loads/{id}/attempt-automatic-recognition` | Always blocked (DR-A05/A06) |
| GET | `/accounting/parties/{id}/ledger\|outstanding\|receivables` | Party AR |
| POST | `/accounting/parties/{id}/opening-balance/post` | ADR-017 controlled |
| GET/POST | `/accounting/party-receipts` (+ allocate/reverse) | Receipts + allocations |
| GET | `/accounting/fuel-pumps/{id}/ledger\|outstanding\|payables` | Pump AP |
| POST | `/accounting/fuel-pumps/{id}/opening-balance/post` | Opening payable |
| GET/POST | `/accounting/pump-payments` (+ allocate/reverse) | Payments; never re-expense diesel |
| POST | `/accounting/diesel-entries/{id}/post` | Credit/cash diesel → payable |
| GET | `/accounting/reports/receivables\|payables\|*-ageing\|unallocated` | Owner/staff |

Drivers are denied all ledger/financial report endpoints.

## Phase 4C capital & acquisition (Ready)

| Method | Path | Notes |
|--------|------|-------|
| GET/POST | `/accounting/partner-capital-accounts` (+ ensure, statement) | Equity capital |
| POST | `/accounting/capital-transactions` (+ reverse) | Owner manage |
| GET/POST | `/accounting/partner-current-accounts` (+ ensure, statement) | ≠ capital |
| POST | `/accounting/partner-current-transactions` (+ reverse) | GL 2400 |
| GET/POST | `/accounting/vehicle-acquisitions` | Investment basis only |
| POST | `.../attempt-capitalize` | Blocked until DR-A11 |

Workbook investment basis ≠ automatic vehicle asset capitalization (ADR-025).

## Phase 4D distribution engine (Ready — calculation only)

| Method | Path | Notes |
|--------|------|-------|
| GET/POST | `/accounting/distribution-schemes` | Vehicle or group target |
| GET | `/accounting/distribution-schemes/{id}` | Versions + stages |
| POST | `/accounting/distribution-schemes/{id}/versions` | New draft version |
| PUT | `/accounting/distribution-scheme-versions/{id}/stages` | Replace draft stages |
| GET | `.../validate` | Readiness + DR-A18 warnings |
| POST | `.../activate` | No overlapping active versions |
| GET/POST | `/accounting/distribution-runs` (+ `/calculate`) | BCMath snapshot |
| POST | `.../lock-snapshot` | Immutable calc; no journals |
| POST | `.../attempt-post` | Always `distribution_posting_policy_blocked` |

Staff cannot manage schemes/runs. Drivers denied. See `docs/PARTNER_DISTRIBUTION.md`.

## Phase 4E loans / FASTag / driver accounting (Ready — approved posting paths)

| Method | Path | Notes |
|--------|------|-------|
| GET/POST | `/accounting/vehicle-loans` | + disburse / payments / statement |
| GET/POST | `/accounting/fastag-accounts` | + recharge / toll / statement |
| GET/POST | `/accounting/drivers/{id}/salary-history` | Effective-dated |
| POST | `/accounting/driver-salary-records` (+ payments) | Accrual ≠ payment |
| POST | `/accounting/driver-compensation-entries/{id}/accrue\|payments` | B-DRV-03 |
| POST | `/accounting/trip-advances/{id}/post` | Silak asset |
| POST | `/accounting/trips/{id}/advance-settlements/post` | Utilize / return / reimburse |
| POST | `/accounting/vehicle-fixed-expenses` | Operating only |
| GET | `/accounting/reports/financial-readiness` | Distribution still blocked |
| GET | `/accounting/drivers/{id}/financial-ledger` | Restricted |

Unknown EMI breakdown → `loan_breakdown_pending`. See `docs/VEHICLE_LOAN_MANAGEMENT.md`, `docs/FASTAG_ACCOUNTING.md`, `docs/DRIVER_ADVANCE_SETTLEMENT.md`.

## Phase 9 mobile reads (Ready — no new journals)

| Method | Path | Notes |
|--------|------|-------|
| GET | `/accounting/vehicle-fixed-expenses` | Default `draft`. Requires `expenses.post`. `posting` is `not_performed` |
| GET | `/driver-compensation/rates` | Historical effective dates. Seed defaults are not written |
| GET | `/fuel-tank-movements` | Unknown tank readings are null |
| GET | `/mileage-reports/fleet` | Required `basis=actual` or `basis=estimated` |

FASTag reversal is not a route. Refunds stay on `POST /accounting/fastag-accounts/{id}/refunds`.

## Local demo accounts

Only when `php artisan db:seed` runs in `local` / `testing`. Password from `DEMO_SEED_PASSWORD` / `config('transport.demo_seed_password')` (default `Password1!`).

| Account | Login |
|---------|-------|
| Platform admin | `platform@transportpro.local` |
| Company A owner/staff/driver | `shree_a.owner@…` / `.staff@` / `.driver@` |
| Company B owner/staff/driver | `maruti_b.owner@…` / … |
| Multi-company owner | `shared.owner@transportpro.local` |

Never use these in production.

## Subscription features

`App\Domain\SaaS\Support\FeatureAccessRules` is the one table of which features open which company routes and offline operations. A refusal is 403 `subscription_feature_denied` with `details.feature_code` and `details.feature_codes`. A new changing company route must be added to its `RULES` or `OPEN_ACTIONS` (a test fails otherwise).

## Complimentary and lifetime free access

Platform super admins give one company access without payment. It is a normal `active` subscription marked complimentary, so the same entitlement checks apply; lifetime access has no end date. Send a `reason` with every action and exactly one of `lifetime`, `expires_on` (last day, company timezone) or `duration_days` when granting or extending. A limit of `null` is unlimited. Endpoints and bodies are in `openapi.yaml` under `/platform/saas/companies/{company}/complimentary`.

## PIN sign-in and diesel corrections (0.23.34)

A driver's app login is switched on from the driver record: `POST /drivers` or `PATCH /drivers/{id}` with `pin` and `pin_confirmation`, or `POST /drivers/{id}/pin` later (ADR-080). The login uses the driver's mobile number; there is one login per number.

`POST /auth/mobile/pin-login` takes `mobile`, `pin` and device fields. When the number has access to several companies the response lists them and `company_id` chooses one. Request and response shapes are in `openapi.yaml`; behaviour changes are in `API_CHANGELOG.md`.

## Mobile sign-in and recovery (0.23.35)

Everyone signs in with `POST /auth/mobile/pin-login` (mobile number, 6-digit PIN). Owners confirm a new phone with an emailed code and reset a forgotten PIN by an emailed link (`POST /auth/mobile/pin/forgot`, page `/account/pin`). Staff and drivers get a new PIN from their owner. Decisions: ADR-081. Deployment and moving existing users: `docs/AUTH_MIGRATION.md`.

## Activity log (0.23.36)

`GET /activity` lists the active company's recorded actions, newest first, paginated. Owners only (`company.activity.read`). `subject` (`trip`, `diesel_entry`, `trip_expense`, `vehicle`, `driver`, `party`, `fuel_pump`, `member`) with `subject_id` gives one record's history. Diesel create and update also accept `bill_amount`; see the changelog.
