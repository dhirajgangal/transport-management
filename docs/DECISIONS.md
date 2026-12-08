# Architecture Decision Record (Phase 0)

## ADR-001 — Modular monolith with shared-DB tenancy

- **Decision:** Single Laravel app; shared MySQL schema; `company_id` isolation.
- **Why:** Fits fleet SaaS scale, simpler ops than DB-per-tenant for early commercial stage; strong app-layer isolation with tests.
- **Status:** Accepted.

## ADR-002 — Laravel 13 + PHP 8.4

- **Decision:** Pin to Laravel `^13` (installed 13.43.0) on PHP 8.4.27.
- **Why:** Current stable line; verified Composer compatibility with installed PHP.
- **Status:** Accepted.

## ADR-003 — Sanctum for web + mobile

- **Decision:** Stateful cookie auth for Super Admin; personal access tokens for mobile devices.
- **Why:** First-party SPA + native mobile without heavier OAuth for v1.
- **Status:** Accepted (implementation Phase 1).

## ADR-004 — Force InnoDB

- **Decision:** `DB_ENGINE=InnoDB` + session `default_storage_engine=InnoDB` in `AppServiceProvider`.
- **Why:** WAMP MySQL 8.4.7 was configured with `default_storage_engine=MYISAM`, which breaks utf8mb4 unique indexes and forbids proper FKs.
- **Status:** Accepted.

## ADR-005 — MySQL for automated tests

- **Decision:** PHPUnit uses `transportpro_testing` on MySQL, not SQLite memory.
- **Why:** Closer parity for decimal, InnoDB constraints, and tenant indexes.
- **Status:** Accepted.

## ADR-006 — Domain-oriented folder structure

- **Decision:** `app/Domain/*` for tenancy/shared kernels; HTTP layer remains thin.
- **Why:** Clear boundaries for accounting-critical logic and future module growth.
- **Status:** Accepted.

## ADR-007 — Platform vs tenant data separation

- **Decision:** SaaS billing/plans/tickets are platform concerns; tenant freight ledgers are company-scoped. No default platform edit of tenant books.
- **Why:** Security + mockup correction (admin boards overstate cross-tenant ops).
- **Status:** Accepted.

## ADR-008 — Do not invent accounting fixes

- **Decision:** Record ₹10,750 profit discrepancy as blocker; no hardcoded reconciling entry.
- **Why:** Prompt + accountant confirmation required.
- **Status:** Accepted.

## ADR-009 — Login identifier is email or mobile

- **Decision:** Tenant and platform login accept a single `login` field resolved against `users.email` **or** `users.mobile`. Email may be null for mobile-only users.
- **Why:** PDF specifies mobile+password; SaaS/admin flows need email; resolves blocker B-06 without forcing one channel.
- **Status:** Accepted (Phase 1).

## ADR-010 — Tenant context via verified membership select + optional header

- **Decision:** `POST /memberships/select` stores active company on session and Sanctum token abilities (`company:{id}`). Optional `X-Company-Id` is allowed only after membership verification.
- **Why:** Avoid blind trust of client-supplied company id while supporting mobile multi-company switching.
- **Status:** Accepted (Phase 1).

## ADR-011 — Platform MFA via built-in TOTP

- **Decision:** RFC 6238 TOTP implemented in-app (`App\Domain\Shared\Support\Totp`); required before platform company APIs when enabled.
- **Why:** Avoid extra dependencies for Phase 1 while meeting MFA requirement for platform admins.
- **Status:** Accepted (Phase 1).

## ADR-012 — Custom role/permission tables (not Spatie)

- **Decision:** Use `permissions` + `role_permissions` with role enum on `company_memberships`. Do not add Spatie `roles` / `model_has_roles` / `model_has_permissions` / `role_has_permissions`.
- **Why:** Tenant roles are fixed (`owner` / `office_staff` / `driver`); avoids duplicate permission systems and keeps membership as the authorization anchor.
- **Status:** Accepted (Phase 1).

## ADR-013 — Preferences on users; branches in Phase 1 foundation

- **Decision:** Persist locale/theme on `users`. Add lightweight `company_branches` in Phase 1 (not deferred entirely to masters).
- **Why:** Checklist requested preferences + branches for SaaS foundation; separate preferences table adds little value for two columns.
- **Status:** Accepted (Phase 1).

## ADR-014 — Suspend company revokes all member device tokens

- **Decision:** Platform suspend deletes Sanctum tokens for every member of that company (including multi-company users).
- **Why:** Fail closed — suspended tenants must not keep calling APIs with prior credentials; multi-company users re-login and select another company.
- **Status:** Accepted (Phase 1).

## ADR-015 — Subscription billing deferred to Phase 6

- **Decision:** Phase 1 implements company lifecycle statuses only (`trial` / `active` / `suspended` / `expired`). Plans, invoices, and payment gateway remain Phase 6.
- **Why:** Prompt 01 places SaaS billing in Phase 6; status gates access now without inventing pricing rules.
- **Status:** Accepted (Phase 1).

## ADR-016 — Phase 2 master table naming

- **Decision:** Use `drivers`, `driver_vehicle_assignments`, and `vehicle_partners` (instead of earlier draft names `driver_profiles`, `vehicle_driver_assignments`, `vehicle_ownerships`).
- **Why:** Align with Phase 2 execution prompt; clearer operational naming. `vehicle_partners.share_type` distinguishes `profit` vs `ownership` until BR-06/B-08 resolve semantics.
- **Status:** Accepted (Phase 2).

## ADR-017 — Opening balances on masters until Phase 4

- **Decision:** Store party/pump opening balance fields on master rows in Phase 2. Do **not** create ledger entries or fake accounting transactions yet.
- **Why:** Phase 2 prompt forbids duplicate ledgers; BUSINESS_RULES still require authorized ledger openings — Phase 4 will post typed `opening_balance` ledger entries from these masters.
- **Status:** Accepted (Phase 2). **Superseded in part by Phase 4B:** controlled preview/post APIs create opening journals + receivable/payable docs; bulk historical cutover still pending.

## ADR-018 — Manual current odometer updates require correction flag

- **Decision:** `PATCH /vehicles` ignores `current_odometer` unless `odometer_correction=true` with a reason. Create sets current from opening odometer.
- **Why:** Prevent silent overwrite of operational history; full correction workflow remains Phase 3+.
- **Status:** Accepted (Phase 2).

## ADR-019 — Trip lifecycle state machine and concurrent trip numbers

- **Decision:** Trip statuses are `draft → assigned → in_progress → completed → verified`, with `cancelled` from non-verified states. Transitions enforced in `TripLifecycleService`. Trip numbers use `T{YYYYMM}{seq}` with row locks per company. Master snapshots stored on assign/update. Cancel requires reason and does **not** delete diesel/expenses.
- **Why:** Matches operational workflow; concurrent-safe numbering; auditability of status changes.
- **Status:** Accepted (Phase 3).

## ADR-020 — Diesel amount snapshot without pump ledgers

- **Decision:** Diesel `amount` is always server-calculated as `litres × rate_per_litre`. Rate defaults from `FuelPumpRateService` applicable rate; overrides require `rate_override_reason`. Phase 3 does **not** post pump payable ledgers (Phase 4).
- **Why:** Prevent client-side amount tampering; keep accounting posting in the ledger phase.
- **Status:** Accepted (Phase 3).

## ADR-021 — Idempotency keys for operational creates

- **Decision:** Optional `Idempotency-Key` header on create POSTs is scoped to `(company_id, user_id, key)`. Same key + same payload replays stored response; same key + different payload returns `409 idempotency_conflict`. Keys expire after 7 days.
- **Why:** Safe mobile/offline retries without duplicate trips/diesel/expenses.
- **Status:** Accepted (Phase 3).

## ADR-022 — Parent trip with child loads (Phase 3.1A design)

- **Decision:** Evolve from single-freight trips to **parent `trips` + child `trip_loads`** (and ordered stops). Backfill one legacy load per existing trip. `trips.freight_amount` remains API-compatible as server-maintained sum of loads. Revenue posts from loads only — never trip freight and load freight together. Shared diesel/expenses stay trip-scoped once.
- **Why:** Workbooks show multi-load rounds (e.g. 9510 JULY `M3=(E3+E4-F3-G3-H3-H4)`) while preserving Phase 3 data and clients.
- **Status:** Accepted (design); implement in Phase 3.1B.

## ADR-023 — Configuration-driven distribution engine

- **Decision:** One generic staged distribution engine (remuneration / residual % / equal split / etc.) with effective dating, draft/active schemes, run snapshots, signed amounts, deterministic rounding, immutable finalized runs + authorized reversals. No hardcoded partner names, vehicle numbers, or percentages in calculation code.
- **Why:** Verified schemes differ by vehicle and month (direct 50/15/15/20 vs 12% then residual; equal `/2` or `/4`).
- **Status:** **Implemented Phase 4D** (calculation + snapshots). Journal posting remains blocked pending DR-A01/A09/A16/A17/A18.

## ADR-024 — Double-entry journal foundation

- **Decision:** Phase 4 accounting uses tenant chart of accounts + balanced journal entries as the single financial source of truth. Subledgers and reports project from journals/documents. Upgrade `Money` to non-float arithmetic before 4A acceptance.
- **Why:** Prevent divergent party/pump/cash totals and support reversals, period lock, and audit.
- **Status:** **Implemented Phase 4A** — see `JOURNAL_POSTING_ENGINE.md`, `CHART_OF_ACCOUNTS.md`.

## ADR-035 — BCMath money arithmetic (T-04)

- **Decision:** `Money` authoritative math uses BCMath string arithmetic at scale 2. API amounts remain strings. Float casts are read-path serialization only.
- **Why:** Prevent binary float drift in journals and freight/fuel calculations.
- **Status:** Accepted (Phase 4A).

## ADR-036 — Source-level financial posting idempotency

- **Decision:** Unique `(company_id, source_type, source_id, purpose)` in `financial_source_postings` with payload hash. HTTP Idempotency-Key (ADR-021) remains for transport retries but cannot alone prevent duplicate financial posts.
- **Why:** Same business event must not post twice under different HTTP keys.
- **Status:** Accepted (Phase 4A).

## ADR-025 — Workbook investment basis ≠ automatic capitalization

- **Decision:** Capture workbook capital/investment figures (e.g. 4680 basis 1,547,000) as capital/acquisition inputs, but do **not** auto-post asset capitalization without accountant-approved mapping.
- **Why:** Workbooks mix purchase price, diesel, and other costs into “મૂળ કિંમત” without statutory classification.
- **Status:** Accepted (Phase 3.1A).

## ADR-026 — Explicit identity reconciliation on import

- **Decision:** Vehicle/partner identity mismatches (notably master `GJ 14 Z 4680` vs workbook `GJ-14-AT-4680`) require explicit mapping records. No silent merge by normalized similarity alone.
- **Why:** Wrong merge corrupts capital, shares, and history across assets.
- **Status:** Accepted (Phase 3.1A); tooling in 3.1B/4G.

## ADR-027 — Revised phase split after workbook review

- **Decision:** Insert Phase 3.1A (docs) + 3.1B (ops extensions) before accounting; split former Phase 4 into 4A–4G (foundation → ledgers → capital → distribution → loans/FASTag/payroll → close/reports → Excel import).
- **Why:** Workbook scope exceeds original single Phase 4; reduces risk of inventing rules mid-implementation.
- **Status:** Accepted (Phase 3.1A).

## ADR-028 — Multi-load is not an overlapping-trip decision

- **Decision:** Multiple loads are children of one parent trip. B-09 (overlapping parent trips for same vehicle/driver) remains a separate product policy and is not resolved by multi-load support.
- **Why:** Avoid conflating operational modeling with concurrency policy.
- **Status:** Accepted (Phase 3.1A).

## ADR-029 — Block overlapping active round trips (B-09 / DR-A19)

- **Decision:** A vehicle may have only one **active operational** round trip at a time. Active = status `in_progress` only. Multiple `draft` / `assigned` trips allowed. Multiple loads and stops within one trip allowed. Starting a second trip while another is `in_progress` is hard-blocked on all API entry points with transactional locking (vehicle row + conflicting trip locks). No owner override unless separately approved. `completed`, `verified`, and `cancelled` do not block. Do not silently cancel or modify conflicting trips; provide a reconciliation report for existing violations. Localized conflict code `trip_overlap_conflict`.
- **Why:** Owner-approved operational policy; prevents concurrent round-trip accounting corruption.
- **Status:** Accepted (Phase 3.1B).

## ADR-030 — Distinct vehicle identity for Z vs AT 4680 (B-10 / DR-A15)

- **Decision:** `GJ-14-Z-4680` and `GJ-14-AT-4680` are **different vehicles**. Maintain independent records for trips, fuel, expenses, capital, partnerships, and financial reports. Never merge by registration number suffix. Preserve exact registration identity on Excel import; do not auto-associate histories.
- **Why:** Owner confirmation; wrong merge would corrupt capital and history.
- **Status:** Accepted (Phase 3.1B); import tooling continues to use explicit `entity_identity_maps` for other variants.

## ADR-031 — સિલક is driver advance (B-11 / DR-A07)

- **Decision:** Gujarati “સિલક” is money advanced to the driver for operational trip expenses — **not** an automatic operating expense. Operational records must separately track advance issued, additional advance, actual expenses, utilization, unused return, reimbursement payable, outstanding unsettled, and settlement history. Only approved actual expenses reduce accounting profit. Do not deduct both advance and actual expenses. Journal posting deferred to Phase 4. Historical workbook Silak deductions are not confirmed expenses — preserve workbook result, imported advance, verified expense, reconciled result, and unresolved difference; flag missing settlement evidence; never invent expenses to match workbook totals.
- **Why:** Owner-approved classification; prevents double-counting advances as expenses.
- **Status:** Classification accepted (Phase 3.1B). Settlement journals + historical evidence remain open (DR-A07-H).

## ADR-033 — Narrow driver freight write with continued commercial read restrictions

- **Decision:** Drivers may optionally **submit** `freight_amount` and `estimated_weight` on loads for trips assigned to them. API may echo those fields on own-load responses. Drivers still must not receive trip-level freight aggregates, profit/contribution previews, party/pump balances, partner capital, or distribution data. Missing freight (`freight_amount_is_set=false`) is distinct from explicit `0.00`.
- **Why:** Client “Driver Login Details” requests optional freight entry; existing BR/FieldVisibility forbid broad commercial exposure.
- **Status:** Accepted (Phase 3.1B).

## ADR-034 — Parent round trip with multiple freight movements (confirmed client rule)

- **Decision:** A client journey such as Amreli → Ankleshwar → Ahmedabad → Deesa → Amreli is **one parent `trips` row** with **N ordered `trip_loads`** (freight movements), not N parent trips. Any valid load count is allowed (not hardcoded to four). Completing one freight movement does **not** complete the parent; only the authorized round-trip complete action does. Shared diesel, driver expenses, advances, and compensation stay at parent trip scope and are counted **once**. Optional `trip_expenses.trip_load_id` is operational traceability only. Empty travel segments (`is_empty_travel`) earn no freight. Missing load freight marks profitability incomplete while exposing `known_freight_subtotal`. Excel/report contract is grouped: one row per freight movement; shared expenses once; monthly aggregation uses parent totals. Final Excel binary export remains the reporting phase.
- **Why:** Explicit client clarification of round-trip vs independent trips; preserves ADR-022/028/029 and B-09.
- **Status:** Accepted (Phase 3.1B delta).

## ADR-032 — Separate ownership / capital / profit / remuneration configs (B-08 / DR-A03)

- **Decision:** Vehicle ownership %, partner capital investment, partner profit-sharing %, and partner remuneration % are **independent** configurations. Do not derive profit-sharing from capital or ownership from profit-sharing. Support effective-dated history; individual / business / joint partner accounts; vehicle and vehicle-group distribution subjects. Validate ownership configurations independently (active ownership must total 100%). Validate direct profit distributions to 100%. Validate sequential distribution stages against their calculation bases; final lines must reconcile to the full approved distributable amount. Example percentages in docs are illustrative only — never hardcode.
- **Why:** Workbooks and owner practice use different ownership vs profit splits (e.g. ownership 50/25/25 with profit 40/30/30 and remuneration 12% before residual).
- **Status:** Accepted for B-08 ownership-vs-profit and DR-A03. Unrelated B-08 items (loss settlement, rented vehicles) remain open.

## ADR-037 — Driver compensation rates, no day cap, travel fare & greasing labels

- **Decision:**
  - Seed defaults (configurable, never hardcoded in calc): salaried daily allowance **₹900**; daily-rate wages **₹1400** (₹2400 was incorrect).
  - **No maximum seven-day compensation limit.** `Total = approved eligible days × applicable daily rate` (BCMath). Trips longer than 7 days are valid. Day-counting inclusivity resolved in **ADR-040**.
  - `ticket_fare` (alias `driver_travel_fare`) = Driver Home-to-Truck Travel Fare (GU: ટિકિટ ભાડું) — actual fare home→truck; not toll; not freight.
  - Greasing GU label corrected to **ગ્રીસ ફોડાય**; EN Greasing expense; actual amount; repeats allowed; once on parent trip (ADR-034).
  - Keep monthly salary, daily allowance, daily wages, actual expenses, advances, settlements, reimbursements separate. Journals implemented in Phase **4E**.
- **Why:** Explicit client answers to B-DRV-01 / B-DRV-02 and rate/label corrections (Nov 2026).
- **Status:** Accepted. Posting implemented Phase 4E; day-counting inclusivity still open.

## ADR-038 — Phase 4E loan / FASTag / driver posting boundaries

- **Decision:**
  - EMI without principal/interest evidence is stored but **not journalled** (`loan_breakdown_pending` / DR-A08).
  - FASTag recharge is prepaid asset (1300); toll is expense (5030); never conflate.
  - Daily compensation accrues once to 2110 (B-DRV-03); payments settle payable only.
  - Driver advances (1200) never reduce P&L; utilization recognizes expense once; already-posted expenses reclass without second expense debit.
  - Financial readiness never enables distribution journal posting.
- **Why:** Workbook EMI/FASTag/salary patterns + approved Phase 4E scope without inventing missing classifications.
- **Status:** Accepted (Phase 4E).

## ADR-039 — Phase 4F reporting, closing, and export boundaries

- **Decision:**
  - Authoritative financial reports derive from posted journals (BCMath); operational contribution remains a separate measure (ADR-034).
  - Company totals count each vehicle once plus unallocated lines; group reports do not double-count in consolidation.
  - Monthly closing workflow supports prepare/validate/calculate/review; **final close returns `closing_policy_blocked`** until DR-A16 (and related) are approved.
  - Vehicle/group review must not alone lock the company accounting period.
  - XLSX/PDF exports use private storage, re-check tenant auth on download, sanitize formula injection, and never grant drivers `reports.export`.
  - Distribution posting, capitalization, and unknown EMI safeguards remain unchanged.
- **Why:** Phase 4F scope requires reporting and closing architecture without inventing unresolved close/distribution policies.
- **Status:** Accepted (Phase 4F).

## ADR-040 — Inclusive trip days, salaried allowance additive, Excel import staging

- **Decision:**
  - Trip compensation days are **inclusive calendar days** in the company timezone: departure and return both count; same-day = 1; Mon→Wed = 3. No seven-day maximum. Invalid ranges (return before departure) are rejected. Cross-month **accounting allocation** of those days remains a separate open policy (DR-A05/A06).
  - Salaried drivers receive daily allowance (default ₹900/day) **in addition to** monthly salary. Example: salary 15,000 + 10×900 = 24,000 total compensation concept. Recognize monthly salary once per salary period; do not double-count allowance via trip expense / advance settlement.
  - Daily-rate default remains ₹1400/day with inclusive days and historical/custom rates preserved.
  - Phase 4G Excel import is **staging + dry-run only**: private upload, parse sheets/rows/cells, explicit identity mappings, validation issues, preview posting plan. `attempt-apply` returns `import_financial_posting_blocked`. Never create journals from unvalidated Excel rows. Never commit customer workbooks.
- **Why:** Explicit client clarifications for day counting and salaried additive YES; Phase 4G import safety.
- **Status:** Accepted (Phase 4G). Supersedes ADR-037 open note on day-counting inclusivity.

## ADR-041 — Cash Credit, online toll, expense entry/post split, operational import

- **Decision:**
  - Cash Credit facilities are distinct from term loans/EMI. Record credit limit and verified opening utilized without inventing rates. Drawdown = Dr cash/bank / Cr 2510 (not revenue). Principal repayment = Dr 2510 / Cr cash (not expense). Actual approved interest posts once to 5310. Do not auto-classify historical EMI as CC interest. Shared multi-vehicle allocation remains open.
  - Online toll (`direct_online` / `liability_settlement`) is separate from FASTag wallet recharge/deduction; exact UPI/bank mechanism is not invented. Duplicate vehicle+date+amount(+ref) blocked.
  - Vehicle daily expenses: authorized staff may `expenses.enter` (draft); owner/`expenses.post` approves journals. Multiple same-date rows allowed; `payment_date` stored. Annual insurance/tax recognition policy remains pending.
  - Import may `commit-operational` after approve (identity outcomes only). Financial apply remains `import_financial_posting_blocked`. Opening balance posting from Excel remains blocked.
  - PDF exports use OFL Noto Sans Gujarati/Devanagari; if mPDF rejects Noto GPOS Lookup Type 5, embed fonts without full OTL and document the shaping limit.
- **Why:** Phase 4G.1 truncated-prompt carry-over; preserve financial safeguards.
- **Status:** Accepted (Phase 4G.1).

## ADR-042 — Offline sync protocol 1.0 (server authoritative)

- **Decision:**
  - Versioned sync protocol with registered devices, bootstrap, incremental pull (`sync_change_log.id` cursors), batched push (max 50), client operation UUIDs + payload hashes, entity maps/versions, tombstones/`visibility_revoke`, conflicts table, retry-safe attachment uploads.
  - Offline writes are an **explicit allowlist** of operational actions only. No generic model API. No journals, settlements, capital adjustments, monthly closing, or distribution posting through sync. Domain services remain the write path; financial posting rules are never bypassed.
  - Idempotency: same UUID+payload replays; same UUID+different payload → explicit conflict. Dependent ops stay `blocked_dependency` until parent is `applied`, then retry same UUID.
  - No silent last-write-wins for financial/critical ops. Drivers never receive freight/profit/balances via sync feeds.
  - Invalid/expired cursors require rebootstrap while **preserving** client pending operations. Subscription billing hooks are placeholders only (Phase 6).
- **Why:** Offline-first mobile needs durable, tenant-safe sync without inventing accounting policy or shipping RN/SQLite in this phase.
- **Status:** Accepted (Phase 5).

## ADR-043 — SaaS subscriptions with compatibility mode and blocked commercial policies

- **Decision:**
  - Introduce platform SaaS tables (`saas_*`) separate from tenant journals. Plans are versioned; subscriptions freeze price/limit/feature snapshots.
  - Existing companies stay `subscription_enforcement=false` (compatibility open) until trial/checkout/platform onboarding — no silent lockout, no automatic unlimited grants.
  - Entitlements enforce auth → membership → role → subscription → feature → quota. Planned features cannot be operational entitlements. Quotas use per-resource `lockForUpdate` rows.
  - Paid activation only via verified provider events (test HMAC adapter). Live gateway, grace period, proration, repeat trials, and automatic renewal charges remain explicitly disabled until approved.
  - Sync rejects unentitled pushes with machine-readable codes while preserving pending ops/attachments.
- **Why:** Ship SaaS control plane without inventing commercial pricing/grace/gateway policy.
- **Status:** Accepted (Phase 6). Supersedes ADR-015 “deferred” note for implementation status.

## ADR-044 — GPS tracking with consent-first sessions and provider-independent ingest

- **Decision:**
  - Backend GPS uses additive tables (`gps_tracking_consents`, `gps_tracking_sessions`, `gps_location_points`, `gps_vehicle_latest_locations`, `gps_tracking_events`) and reuses sync devices, trips, and driver assignments.
  - Tracking requires verified membership, registered device, assignment, approved work context, informed consent (policy version), and `gps.tracking` entitlement. No remote consent override by owners/partners/Super Admin.
  - Location ingest is batched with client UUIDs + payload hashes; late points never overwrite newer latest locations; per-point ACKs support offline retry.
  - `gps.tracking` catalog availability is **available** after backend verification; mobile E2E remains prompt 02. Planned features (e.g. `eta.provider`) stay non-operational even in compatibility mode.
  - Private broadcast contracts exist; live WebSocket delivery is not claimed unless configured. Polling latest-location is the safe fallback.
  - Retention purge is disabled until days + enable flag are approved; no indefinite retention as an approved production default.
- **Why:** Deliver live-tracking backend/privacy controls without inventing map providers, ETA, retention policy, or shipping RN GPS collection.
- **Status:** Accepted (Phase 6.1).

## ADR-045 — Manual-first multi-bank FASTag with optional provider connections

- **Decision:**
  - Keep a single FASTag financial ledger (`fastag_accounts` / `fastag_transactions`). Add optional `fastag_providers`, `fastag_connections`, effective-dated `fastag_vehicle_mappings`, `fastag_sync_runs`, and reconciliation link stubs.
  - Manual account creation and posting never require a bank connection or credentials. Unknown openings use `opening_balance_known=false` (not fabricated verified zero).
  - Aggregates (`trip_aggregate` / `daily_aggregate`) record expense with explicit `funding_source`; wallet is deducted only when `funding_source=wallet`.
  - Provider adapters are interface-based; only synthetic `TestFastagProvider` is enabled. Live banks remain planned/`fastag_live_api_disabled`. Retrieve never auto-journals in 6.2A.
  - Feature `fastag.multi_provider` available; `fastag.auto_sync` / trip matching / balance alerts / GPS reconciliation stay planned. Unavailable auto-sync must not block manual FASTag.
- **Why:** Support real multi-bank fleets and offline-capable manual books without inventing live bank integrations or double-posting future imports.
- **Status:** Accepted (Phase 6.2A).

## ADR-046 — FASTag statement staging, synthetic sync, and reconciliation without double expense

- **Decision:**
  - Statement import (XLSX/CSV) and test-provider sync **stage** into `fastag_staged_transactions`; journals are never created from upload/sync alone.
  - Reconciliation links + allocations match staged rows to individual/aggregate/online tolls. Equal amount alone is insufficient. Aggregate many-to-one (e.g. ₹1360 ↔ 350+420+280+310) links evidence without posting another expense.
  - Differences require review; original posted journals are not silently rewritten. Explicit `create_journal=true` may post once for previously unrecognized individual tolls under period locks.
  - `fastag.statement_import`, synthetic `fastag.auto_sync`, and suggestion-only `fastag.trip_matching` are available; `fastag.balance_alerts` and `fastag.gps_reconciliation` remain planned. Live bank adapters stay disabled pending B-FASTAG-01.
  - Manual FASTag remains fully independent of import/sync availability.
- **Why:** Close the double-counting risk before any live bank feed while shipping operable import/recon tooling on synthetic data.
- **Status:** Accepted (Phase 6.2B). Superseded in part by ADR-047 for `fastag.auto_sync` naming/availability.

## ADR-047 — Parent-trip fuel mileage methods and FASTag sync entitlement clarity

- **Decision:**
  - Calculate KM/L once per parent round trip using odometer distance. Support `tank_balance`, `full_tank_to_full_tank`, and `purchased_fuel_estimate` without imposing an unapproved default method (client preference pending).
  - Unknown tank readings remain unknown; estimated results are labeled and excluded from verified warnings; GPS distance stays observational.
  - Mileage snapshots never create expense journals; purchased diesel accounting unchanged; consumed-fuel cost/KM withheld until valuation policy exists.
  - Weighted reports use Σdistance/Σfuel. Cross-month allocation remains pending.
  - Correct FASTag entitlements: `fastag.auto_sync` / `fastag.live_sync` = **planned** (live banks). Runtime test sync uses `fastag.sync.synthetic` (**available**, non-production). Manual FASTag + statement import remain independently available.
- **Why:** Deliver client trip mileage without inventing fuel costing or advertising synthetic FASTag sync as a live bank product.
- **Status:** Accepted (Phase 6.3).

## ADR-048 — OpenAPI 0.19.0 is the frontend contract; catalog-planned features cannot be sold

- **Decision:**
  - Every supported `GET|POST|PUT|PATCH|DELETE` under `/api/v1` is an OpenAPI operation with a unique `operationId`. HEAD and OPTIONS are not operations. Non-API framework routes (CSRF cookie, `/up`, `/`, broadcasting auth, `/storage`) stay outside the mobile/Super Admin contract.
  - Decimal money and quantities in newly documented bodies are strings (`DecimalString`), not JSON numbers. Null stays null.
  - A feature whose catalog definition is `planned` cannot be upserted to `available`/`implemented` and cannot be placed on a plan version, even if its database row is edited. `fastag.sync.synthetic` remains catalog-available; live bank adapters stay unregistered.
- **Why:** Frontend generation was blocked on 136 undocumented routes, and plan assignment previously trusted a mutable row that `seedDefaults()` only happened to reset.
- **Status:** Accepted (Phase 7-PRE). No new business endpoints. Live banks and the live payment gateway stay disabled.

## ADR-049 — Super Admin is a Vite SPA on the Sanctum cookie

- **Decision:**
  - `super-admin/` is the only Super Admin application. It is React 19, TypeScript 5.9 strict, Vite 8, Tailwind 4.
  - Types come from `packages/api-contract/schema.ts`, generated by `openapi-typescript` 7.13.0. Decimal strings stay strings.
  - Authentication is the Sanctum session cookie and CSRF cookie. The SPA does not store bearer tokens.
  - Phase 7 screens are login, MFA, shell, dashboard, companies, and profile. Missing platform APIs render a blocked panel. Plan, subscription, and audit workflows wait for Phase 8.
- **Why:** The backend contract was ready and the Super Admin directory was still a placeholder.
- **Status:** Accepted (Phase 7). Live banks, the live payment gateway, and React Native stay out of this phase.

## ADR-050 — Phase 8A uses the existing plan and catalog APIs

- **Decision:**
  - Plan list, create, edit, archive, activate, and new versions use the existing `/platform/saas/plans` routes. There is no new business endpoint.
  - `GET /platform/saas/plans` returns `current_version` and `versions`. Prices stay decimal strings. A null resource limit means unlimited, not zero.
  - The new-version form starts from the current version so a price edit does not drop entitlements. Saving a version still creates a new immutable row. Existing subscriptions keep their contracted version.
  - Planned catalog features and `fastag.sync.synthetic` are not customer-plan checkboxes. The server still rejects planned codes.
  - Company subscription, billing, and audit screens wait for Phase 8B.
- **Why:** The SaaS plan service already freezes versions. The Super Admin needed those fields in the contract and on screen without inventing proration or a live gateway.
- **Status:** Accepted (Phase 8A). Live banks, the live payment gateway, and React Native stay out.

## ADR-051 — Phase 8B uses the existing subscription, billing, and audit APIs

- **Decision:**
  - The Super Admin subscription directory is the paginated company list. Each row loads `GET /platform/saas/companies/{company}/subscription`. There is no platform subscription index, so platform totals stay unavailable.
  - Trial extension, suspend, reactivate, enforcement, and applying a stored plan-change request use the existing platform routes. Renewal stays unavailable because no platform renewal route exists.
  - Billing is the per-company invoice and payment history. Amounts stay decimal strings. Provider `test` is synthetic. Provider payloads are not shown.
  - The audit screen is `GET /platform/audit-events`. It is read-only. The UI redacts secret-like metadata and does not show IP addresses.
  - OpenAPI 0.19.3 documents those existing responses. It adds no business route and no migration.
- **Why:** The SaaS services already own the state changes. The Super Admin needed those screens without inventing proration, a live gateway, or a platform-wide total.
- **Status:** Accepted (Phase 8B). Superseded for the directory and audit detail by ADR-052. Live banks, the live payment gateway, and React Native stay out.

## ADR-052 — Phase 8C platform reads use stored subscription snapshots

- **Decision:**
  - The current subscription is the newest `saas_subscriptions` row for a company. Lifecycle counts are mutually exclusive on that row, plus `none` for a company with no row.
  - Contracted monthly recurring revenue includes only a current `active` row with a non-null `price_snapshot` and a known interval. Monthly uses the snapshot. Yearly uses `Money::divide(snapshot, 12)`. Currencies stay separate. There is no exchange rate.
  - Trials, expired, suspended, cancelled, past-due, and pending-payment rows are excluded from contracted MRR. An active row with a null price or interval is excluded and counted as incomplete. An empty set is an empty currency list, not a fabricated zero.
  - Verified collected revenue is payment status `verified` whose provider is not `test`. Synthetic test-provider amounts are a separate total. Outstanding invoices are unpaid `issued` totals. Pending invoices add unpaid `draft` totals. No partial allocation is invented.
  - Upcoming rows are period or trial end dates inside 30 days. `automatic_renewals.available` is false.
  - Growth counts current subscriptions whose `started_at` falls in the requested Asia/Kolkata range. If every point is zero, the client does not draw a chart.
  - Platform SaaS reads ignore the tenant global scope and filter by company id. Audit API metadata is redacted. Stored rows stay intact. Payment payloads are not returned.
  - Profile locale and theme remain the supported platform preferences. Billing settings and provider secrets are not collected. `live_gateway_enabled` is reported and stays false.
- **Why:** The dashboard and directory were summing or fetching one page. Platform totals have to come from the stored snapshots, and secrets have to be removed on the server.
- **Status:** Accepted (Phase 8C). Live banks, live charges, proration, grace, repeat trials, downgrades, and React Native stay out.

## ADR-053 — Phase 9 adds mobile read contracts and withholds FASTag reversal

- **Decision:**
  - `GET /accounting/vehicle-fixed-expenses` lists stored rows. The default status is `draft`, which is the status `VehicleFixedExpenseService::enter` writes. The read requires `expenses.post`. `expenses.enter` can create a draft and cannot list the approval queue. The response `posting` is `not_performed`.
  - `GET /driver-compensation/rates` returns stored current and historical rates with effective dates. `suggested_seed_defaults` reports INR 900.00 salaried daily allowance and INR 1400.00 daily-rate wages. The read does not write or overwrite company rates. A driver receives only that driver's rows plus company defaults.
  - `GET /fuel-tank-movements` lists transfers, drains, and other movements. Opening and closing litres are copied from the trip fuel reading only when that reading is known. Unknown readings are null.
  - `GET /mileage-reports/fleet` requires `basis=actual` or `basis=estimated`. The two bases are never combined. No measurement method is selected when the query omits `basis`. Weighted distance is divided by eligible fuel. Vehicles without an eligible snapshot are counted. `cross_month_allocation_policy` stays `pending`.
  - No FASTag reversal route is added. Refunds already exist. Reversing a toll that is linked to a trip expense would invent a void-expense policy while B-02 is open. Original journals stay unchanged.
  - Mobile bearer tokens stay separate from the Super Admin session cookie. There is no refresh-token protocol. Future React Native storage must use platform secure storage. Ordinary AsyncStorage and unencrypted SQLite are not acceptable for tokens.
  - Eleven signed-in Super Admin screenshot candidates remain unapproved. The three matching baselines stay in place. `updateSnapshots` stays `none`.
- **Why:** The mobile kit needed those reads, and the existing services already defined the behavior. The missing reversal does not.
- **Status:** Accepted (Phase 9). React Native, Expo scaffolding, live bank sync, and the live payment gateway stay out.

## ADR-054 — Offline queue stays closed until SQLCipher is verified

- **Decision:** The mobile client implements sync protocol 1.0 in memory and refuses to insert pending operations, entity cache, or attachment rows when `PRAGMA cipher_version` is empty. Expo Go uses ordinary `expo-sqlite` and therefore stays online-only. A failed encryption probe does not create a second plaintext database and does not delete existing quarantined rows. Financial posting stays on the online accounting routes. GPS collection stays out.
- **Why:** The handoff requires SQLCipher before operational data is stored, and Expo Go cannot prove that cipher.
- **Status:** Accepted (Mobile Phase 5). Production sync is not claimed.

## ADR-055 — A transfer is identified by its client UUID

- **Decision:**
  - `payment_account_transfers.client_uuid` is required by the API and unique per company. It is the journal `source_id`, replacing the key built from accounts, date and amount.
  - The endpoint uses ADR-021 response replay. Only successful responses are stored. `client_uuid` still returns the original transfer after the key expires or when no header is sent. Different details, or a different user, return `409 idempotency_conflict`.
  - Deadlocks and unique-index collisions retry the whole transaction up to 10 times with a short random delay. Lock wait timeouts are not retried, because each attempt could block for the server's full timeout. `IdempotencyService` is unchanged for other endpoints.
  - `client_uuid` is required, not optional: without it, a retried request would now post the money twice.
  - Existing rows are not backfilled or repaired. No unique index is placed on `journal_entry_id` while old rows may share a journal (B-23).
- **Why:** Two legitimate transfers with matching terms produced two documents and one money movement.
- **Status:** Accepted. Receipt, pump payment and allocation replay are not covered.

## ADR-056 — An unconfirmed transfer is saved on the device until resolved

- **Decision:**
  - Before sending a transfer, the mobile app saves the exact request in SecureStore, one per user, company and API server. If saving fails, nothing is sent.
  - The record is removed only when an answer proves the outcome:
    - Posted: a success response, or a status lookup, describing the same `client_uuid`, company, accounts, amount and date.
    - Cancelled: the cancel response naming this `client_uuid`, or `409 transfer_cancelled` on a status lookup addressed to it. A `409 transfer_cancelled` answering the transfer POST is confirmed by that lookup first.
    - Never postable: a first attempt rejected with `422 same_payment_account`, `422 invalid_transfer_amount`, or validation errors naming only request fields. The same bytes get the same answer on every delivery.
  - `409 idempotency_conflict` and `409 source_posting_conflict` are reconciled by a status lookup. Any other 409 keeps the record without another request.
  - 401 and `account_inactive` keep the record and pass to session handling. Every other answer, including 403, 404, 429, other 422 codes, server errors, lost connections and unrecognised bodies, keeps it. So does any content rejection of a resend.
  - `Retry-After` on 429 or 503 is honoured in full, with no upper limit below the server's value. It is stored with the record and also timed on a monotonic clock while the app runs; both must have passed. A clock set back past the start of a wait restarts the full wait. An HTTP date is measured from the response's `Date` header. Until the wait ends, the app makes no request for that transfer, and it sends nothing by itself afterwards.
  - The record survives restart, logout, session expiry and company switch, and is shown only to its owner. While it exists, no new transfer can be entered.
  - The user may resend the same bytes under the same key (no age limit, because `client_uuid` is permanent on the server), check its status, or discard it. Discard asks the server to cancel the key (ADR-057). The earlier rule, a status check and a two-minute wait, was replaced before release because a delayed request could still post.
  - The app itself sends nothing automatically or while offline. Android's network layer can redeliver an identical request after 408, 503 with `Retry-After: 0`, a redirect, or a lost reply on a reused connection (observed on the emulator). The server key makes that harmless for transfers, so every money mutation needs server-side replay protection.
- **Relation to ADR-054:** this is not the offline queue. It holds at most one request per identity, in SecureStore rather than SQLite, and transfers remain online-only.
- **Why:** On the Android emulator, re-entering an uncertain transfer after an app restart posted it twice.
- **Limits:** Uninstalling, clearing app data or changing device loses the record. Another user or device can still enter the same transfer. Receipts and pump payments are not covered.
- **Status:** Accepted (owner approval, 28 November 2026).

## ADR-057 — Discarding a transfer cancels its key on the server

- **Decision:**
  - `POST /accounting/payment-account-transfers/{clientUuid}/cancel` closes a `client_uuid` so it can never post. It requires `accounting.manage`, is company-scoped, posts no journal, and is safe to repeat.
  - A cancellation is a `financial_source_postings` row with status `cancelled` and no journal, under the same unique key a transfer inserts. Exactly one of the two can commit, at either REPEATABLE READ or READ COMMITTED. No migration.
  - If the transfer has already posted, cancellation reports `posted` with the transfer and changes nothing.
  - `JournalPoster` refuses a cancelled source. The transfer POST and the status lookup answer `409 transfer_cancelled`. Cancellations are audited as `payment_account.transfer_cancelled`.
  - The mobile app removes a saved transfer on Discard only when the answer carries the same `client_uuid`.
- **Why:** A request delayed on its way could post after the user had been told it was not posted, so a re-entered transfer moved the money twice. No waiting period bounds that delay.
- **Limits:** A cancellation cannot be undone; a new transfer needs a new `client_uuid`. A saved record that cannot be read has no usable key and still needs a manual check. Cancellation does not reverse a posted transfer.
- **Status:** Accepted (owner approval, 28 November 2026).

## ADR-058 — Platform support is read-only

- **Decision (owner decision D1, 28 November 2026):** `platform.role` runs on the whole `/platform` route group after authentication and MFA. `super_admin` may use every method. `support` may use only GET, HEAD and OPTIONS (`403 platform_role_forbidden`). A platform account without a recognised role is refused (`403 platform_role_missing`).
- **Why:** The `platform` middleware checked only `is_platform_admin`, so support could suspend companies, change plans and enable enforcement. A group-level rule covers future routes by default.
- **Related:** Plan changes apply only through a company-bound route (B1-S1), and billing history returns each payment's `saas_invoice_id` (B1-S2). Contract 0.20.0.
- **Limits:** No per-action permissions, and no API to manage platform users or roles. Any support write needs a new decision.
- **Status:** Accepted (owner approval, 28 November 2026). Backend and Super Admin roll out together; not yet released.

## ADR-059 — Platform operators join by single-use invitation

- **Decision (owner decision D2, 28 November 2026):** A super admin invites by name, email and platform role. The link holds a random 64-character token in the URL fragment; only its SHA-256 is stored. It works once and expires after 72 hours. Resending replaces the token. There is no temporary-password path. Only one invitation per email can be open, and an email used by any account cannot be invited.
- **Mail:** Sent synchronously so the token is never queued; a send failure rolls the change back. `log` and `array` mailers are accepted only in local and testing environments. Elsewhere invitations are refused unless a delivering transport and a non-local `SUPER_ADMIN_URL` are configured.
- **Access:** Platform users, invitations and sessions are super admin only, reads included. A super admin cannot deactivate their own account or the last active super admin; super admin rows are locked while this is checked. Deactivation ends all web sessions and tokens of the account. Session IDs leave the server only as SHA-256; payloads never.
- **Limits:** Role change and MFA reset were added later (ADR-061, ADR-062).
- **Status:** Accepted for progression (28 November 2026); not released.

## ADR-060 — Platform MFA is mandatory and bound to the session

- **Decision (owner, 28 November 2026):** Every platform account, existing ones included, must set up TOTP and verify it before any platform route. The pass is recorded in the browser session, tied to the current secret, and lasts 12 hours. Replacing an enrolled authenticator needs a verified session.
- **Why:** MFA was optional. The pass was stored on the account, so one device verifying opened a second session that knew only the password, and a password-only session could replace the authenticator.
- **Limits:** An account without MFA enrols with its password at the next sign-in. A TOTP code can be reused within its time window. Recovery is in ADR-062.
- **Status:** Accepted for progression (28 November 2026); not released.

## ADR-061 — Platform roles are fixed and changed by super admins

- **Decision:** Only `super_admin` and `support` exist; support stays read-only (ADR-058). A super admin may change another operator's role. Own role cannot be changed. The last active super admin cannot be demoted: role changes, deactivation and MFA reset lock all super admin rows in one order, and the actor must still be an active super admin with MFA under the lock. The new role applies from the next request.
- **Status:** Implemented; awaiting approval.

## ADR-062 — MFA recovery codes, step-up and reset

- **Decision:** Confirming an authenticator issues ten random 16-character codes (30-symbol alphabet), stored as SHA-256, shown once, each usable once after the password sign-in. Regeneration needs a verified session plus password and authenticator code. Replacing an authenticator needs the same, accepting a recovery code, and keeps the old one until the new one is confirmed. Another super admin may reset an operator's MFA with their own password and authenticator code; this removes the authenticator and codes and ends all sessions and tokens. Nobody resets their own. Sensitive actions and refused attempts are audited.
- **Limits:** After a reset, or for a never-enrolled account, the password alone enrols a new authenticator at the next sign-in. Accounts enrolled before C3.3 have no codes until they generate them. A sole super admin who loses both authenticator and codes needs database work.
- **Status:** Implemented; awaiting approval.

## ADR-063 — Platform passwords need twelve characters

- **Decision (owner, 28 November 2026):** Platform accounts only: invitation acceptance, password change and password reset. Tenant, driver and mobile rules stay at eight. Sign-in applies no length rule.
- **Status:** Implemented; awaiting approval.

## ADR-064 — Route stops are written by the office only

- **Date:** 4 December 2026
- **Decision:** Only trip managers add, edit or delete trip stops. Drivers read the stops of their own trips. The driver add and update actions in the V2.1 `route-stops` and `stop-update` designs are not built.

## ADR-065 — Drivers record stop progress and delivery evidence

- **Date:** 4 December 2026
- **Decision:** Supersedes ADR-064 in part, on the client's instruction. On their own trip while it is in progress, a driver may record a stop's arrival and completion (server time, once) and add delivery evidence. Adding, editing and deleting stops, and every commercial field, stay with the office.

## ADR-066 — Driver salary advances are held apart from trip advances

- **Date:** 4 December 2026
- **Decision:** On the client's requirement, money drawn against salary is recorded in its own asset account (1210), never in trip advances (1200). Setting it against a month's salary is a manual step (Dr 2100 / Cr 1210); nothing is set off automatically.
- **Open:** accountant confirmation of the two journals; there is no reversal for a salary advance, allocation or salary payment yet.

## ADR-067 — Archived masters are restorable

- **Date:** 4 December 2026
- **Decision:** On the client's instruction, users with masters.manage can list and restore archived parties, fuel pumps, partners, vehicle groups, vehicle types, expense categories, locations, routes and materials. A restore is refused when a live record holds the same name (expense categories: code). Archived records still hold their unique name. History, balances and reports are not changed. No plan quota applies to these masters; subscription write restrictions do.

## ADR-068 — Payment accounts use eligible cash and bank ledgers only

- **Date:** 4 December 2026
- **Decision:** Approved by the owner. An ordinary payment account may point only to an active, postable asset account classified `cash`, `petty_cash` (cash type) or `bank` (bank type). Backend and mobile enforce it from `accounts.cash_kind`, never from names. Cash Credit and FASTag keep their own workflows. Existing mappings are not changed or checked.

## ADR-069 — A cash classification is set once

- **Date:** 4 December 2026
- **Decision:** On the instruction to complete safe ledger classification. A company's own active, postable asset ledger without a classification may be marked cash, petty cash or bank once. System ledgers, other classes, and a ledger mapped to a payment account of the other type are refused. The classification cannot be changed or cleared. Journals and mappings are not touched.
- **Status:** Implemented; awaiting approval.

## ADR-070 — Client-confirmed freight, credit, month and advance rules

- **Date:** 5 December 2026
- **Decision:** (1) Freight is recognised after goods delivery. (2) Party credit days are calculated from the trip start date. (3) A cross-month trip is assigned to the trip-start month for business reporting. (4) Excess salary advances remain recoverable, with manual office-controlled recovery.
- **Status:** Recorded. Not implemented. No accounting posting is enabled by this record; freight recognition stays blocked (ADR-033) until implementation and accountant confirmation are approved. Open points are in `PENDING_BUSINESS_DECISIONS.md`.

## ADR-071 — Driver visibility and permissions stay as they are (Q14)

- **Date:** 5 December 2026
- **Decision:** Approved by the client. The driver application, dashboard, data visibility and role permissions are unchanged; trip, expense, diesel, advance and compensation features stay within currently enforced restrictions; office-managed entries on behalf of drivers are preserved; there are no custom driver permissions. Drivers see no party accounts, freight revenue, company profit or other drivers' data. Financial visibility is not widened and no unapproved earnings calculation is enabled.
- **Status:** Recorded. Accepted. No development required unless existing functionality is broken. The design-only earnings figure is deferred, not a mandatory release requirement; the `compensation` screen is not complete. Office staff custom permissions remain a separate pending decision. Unresolved accounting dependencies stay blocked.


## ADR-072 — Shared feedback components, no native alerts (Phase 8.1)

- **Date:** 6 December 2026
- **Decision:** The app has no native `Alert.alert`. Feedback goes through `Toast` (success, error, warning, info, queued, synced), `ConfirmationDialog` (primary, danger, warning, info tones with icons), `NoticeDialog` (one button) and `ProcessingDialog` (no button, Back does nothing). A success toast is shown only after the server confirms; an entry kept on the phone uses the queued toast. Repeated identical messages show once. Destructive confirmations keep their dialogs; dismissing a dialog never confirms.
- **Status:** Implemented in `mobile/`. Android's date picker follows the phone's system language; a per-app language needs native locale configuration and is not changed here.


## ADR-073 — Route-first trips and saved-place selection (Phase 8.2)

- **Date:** 6 December 2026
- **Decision:** Trip cards, lists, the driver home, details and trip pickers lead with the route; the trip code is small and muted. The route is built from the parent trip's loads in recorded order (`tripPlaces`), shown in full up to six places and as first → … → last beyond that, with a "Round trip" mark when it ends where it began. Trip details show the ordered timeline. Places come from the existing Location Master (no new table): `LocationSelect` lists recently used places first, searches name, city and state, and lets a user with `masters.manage` add a missing place without leaving the form. Duplicates are refused by name, city and state ignoring case and spacing. Hindi and Gujarati names are searchable only as typed; there are no translated name columns.
- **Status:** Implemented. Release-quality issues recorded, not suppressed: 26 PHPStan errors in platform and SaaS files, and `composer lint` failing repository-wide on files outside this work.

## ADR-074 — Complimentary and lifetime free access

- **Date:** 7 December 2026
- **Decision:** Free access is a marked row in `saas_subscriptions` with its own feature and limit snapshot, enforced by the existing `EntitlementService`; there is no second subscription system. A grant without a commercial plan is labelled by an archived system plan `COMPLIMENTARY`. Granting closes any open trial, paid or pending subscription. "All features" is every active, built catalog feature at the time of granting, excluding the non-production synthetic FASTag sync; features released later are added with Manage Features and Limits. Converting to paid issues an invoice and, without a received payment reference, waits in `pending_payment` like any assigned plan (no grace period). Unpaid invoices of a replaced subscription are kept unchanged.
- **Status:** Implemented in API, Super Admin and the mobile subscription screen.

## ADR-075 — Subscription features are enforced centrally by the API

- **Date:** 7 December 2026
- **Decision:** Owner instruction: a disabled feature is refused by the backend, not only hidden. One table (`FeatureAccessRules`) maps company routes and offline operations to the existing catalog codes and is applied through the existing `EntitlementService`. A rule lists alternatives, so records shared by modules open with any of them. Parties, fuel pumps and staff have no catalog code of their own: parties open with `trips.manage`, `ledger.party` or `accounting.core`; pumps with `diesel.manage` or `ledger.pump`; staff are held by the users limit. Reads of existing records stay open. Starting, completing, verifying, approving, paying, reversing and closing what exists stays open, and money still owed can be received or paid. Companies without subscription enforcement are unrestricted, and locked subscriptions keep their existing write rules.
- **Status:** Implemented in API, mobile and Super Admin.

## ADR-076 — Mobile number and PIN for office staff and drivers

- Status: implemented 8 December 2026, waiting for owner approval. Owners and platform admins are unchanged; password sign-in keeps working.
- The PIN belongs to one company membership, is stored as a peppered hash and is never a default. Common PINs are refused.
- Five wrong tries lock the number for 15 minutes, then 60, then 24 hours. A PIN session lasts 90 days, works in that one company, and at most 3 devices are kept. Setting or removing a PIN ends those sessions.
- Giving a PIN while inviting activates the member directly, as creating a driver login already does.
- Known limits, addressed 8 December 2026: a phone that signed in before has its own lock, so guessing from another phone no longer locks it. See ADR-078 for the key lifecycle.

## ADR-077 — Diesel edits keep historical rates and posted values

- Status: implemented 8 December 2026. Follows ADR-020: a stored rate is a snapshot.
- The rate is resolved for the entry date. A typed rate is added to the pump history only when asked, with `masters.manage`; earlier rows are never edited.
- A posted purchase is corrected, never edited in place: the original journal is reversed on its own date, a correction journal is posted, and the pump payable is updated. Owner-level permission (`accounting.reverse` or `accounting.manage`) and a reason are required; before and after are kept. Closed months, cash↔credit, an amount below what was paid, and a pump change on a paid bill are refused until the owner decides (BLOCKERS).
- A meter reading typed wrongly at start or finish may be corrected until the trip is verified, with a reason; the odometer history keeps both.

## ADR-079 — Diesel rate is the rate on the bill

- Status: implemented 8 December 2026 (UAT-013), waiting for owner approval. Follows ADR-020 and ADR-077.
- The pump form no longer asks for a rate. The pump rate history (owner panel on the pump) is unchanged and is suggested first.
- Final UAT round: no reason is asked for a bill rate that differs from the pump rate; the bill rate is always stored and the entry is marked `rate_overridden`. The mobile "Only this entry / Save for pump too" choice is removed; `save_rate_to_pump` still works for older apps (`masters.manage` only). Reasons stay for corrections of verified and posted entries.
- With no pump rate for the date, the form suggests the last rate paid at that pump on or before the entry date, from verified bills or bills not entered by a driver. Typing another rate needs no reason, because nothing on file is overridden.
- Offline entries for a pump with no rate carry the typed rate.

## ADR-078 — PIN key lifecycle

- Status: implemented 8 December 2026, waiting for owner approval.
- Problem: PIN hashes were peppered with `APP_KEY`, so rotating it invalidated every PIN.
- Each PIN stores `pin_key_id`. `PIN_KEYS` lists `id:secret` pairs and `PIN_KEY_ID` names the one for new PINs; with none set, `APP_KEY` is used as before. PINs without a key id are checked against `APP_KEY` and `APP_PREVIOUS_KEYS`.
- A successful sign-in re-hashes the PIN with the current key. A retired key may be removed once `php artisan pin:keys` shows no PIN using it.
- Not built: owner approval of a new device before PIN sign-in. Proposed as an optional company setting (BLOCKERS).

## ADR-080 — One login per driver: mobile number and PIN on the driver record

- Status: implemented 8 December 2026 (UAT-014, final UAT round), waiting for owner approval. Builds on ADR-076 (PIN sign-in) and ADR-078.
- The driver form has an "Enable app login" switch. With it on, the driver's own mobile number and a PIN typed twice (`pin`, `pin_confirmation`) create or reuse the login in the same transaction as the driver; nothing is saved if either fails. No email or password is asked; the login gets a random password nobody sees.
- The details card shows whether login is on, the registered mobile and whether a PIN is set, with Enable login, Change PIN or Disable login. The keypad opens only in a bottom sheet. Disable removes the PIN and ends every session; the login and records stay.
- Editing other driver fields never touches the login. Changing the mobile number moves the login (`user.mobile`), ends its sessions and forgets its known phones, with an audit entry. It is refused with `login_mobile_shared` when that login is used in another company or by a platform admin, and with `mobile_in_use` when another user has the number.
- Only users who can manage driver access may send a PIN or move a login. Owners and Super Admin sign-in are unchanged. Staff are team members: the invite takes a mobile number and a PIN typed twice, or a password when app login is off.
- `pin_confirmation` is optional on the existing PIN endpoints so the installed app keeps working; the old `create-login` endpoint is unchanged.

## ADR-081 — One mobile sign-in: mobile number and 6-digit PIN, email recovery for owners (UAT-017)

- Status: implemented 8 December 2026 on the owner's final policy, uncommitted. Supersedes the 4-digit and "owners use a password" parts of ADR-076 and ADR-080. Super Admin sign-in is unchanged.
- Two credentials, one login screen. Staff and driver PINs stay on the membership and are set by that company. An owner's PIN is on the user, set only by that person, and opens only companies they own. So no company can set, reset or learn an owner PIN, and a company-set PIN never opens another company.
- Every PIN session is bound to one company (as before). An owner of several companies chooses at login.
- Owner phones are confirmed with a 6-digit code to the verified email (10 minutes, 5 tries); the same code verifies the email at registration. A device id alone proves nothing.
- Reset and set-up links: random 64 characters, stored as SHA-256, single use, a new one replaces the old; reset 15 minutes, partner set-up 24 hours. The token travels after `#`, so it is in no server log. Mail is sent after the response (forgot) and never queued.
- Adding, removing or changing an owner asks for the acting owner's PIN. A number already used by another company cannot be made an owner with a new email unless that person verified an email themselves.
- Disable login sets `login_disabled_at`: PIN, old password and existing tokens are refused for that company only.
- Migration: `pin_migrated_at` is set at the first 6-digit sign-in; only then are passwords and 4-digit PINs refused for that membership (`docs/AUTH_MIGRATION.md`).
- No SMS provider or paid service was added. Co-owners are role `owner`; there is no separate co-owner role.

## ADR-082 — A diesel bill entered by amount keeps that amount

- Status: implemented 8 December 2026 on the owner's instruction. Amends ADR-020.
- `diesel_entries.entry_basis` (`litres` or `amount`, default `litres`, migration `2026_12_08_140000`). `bill_amount` on create or update stores the amount exactly; litres = amount ÷ rate, 3 decimals.
- An update that changes neither litres nor rate keeps the stored amount, so older apps editing a note cannot alter it.
- Consequence: for `amount` entries, litres × rate may differ from the amount by a few paise. Ledgers, payables and reports use the stored amount.
- Offline diesel entry has no amount mode.

## ADR-083 — Company activity log for owners; dashboard asks only for what the plan includes

- Status: implemented 8 December 2026 (UAT-016, UAT-018), uncommitted. UAT-016 had no specification beyond its title.
- `GET /activity` reads the existing `audit_events`: company-scoped, optional record filter, 8 record types. Permission `company.activity.read`, owners only. No IP addresses or raw payloads; platform, sync-device and housekeeping events are hidden.
- Old → new values are recorded for diesel corrections. Offline-applied operations are logged under the person who made them (`via: offline`).
- Dashboard and Accounts request a money report only when the entitlement list includes it, and show "Not in your plan" otherwise. The API keeps enforcing (ADR-075). Decisions go by feature keys, never plan names.

## ADR-084 — An existing account moves to a PIN by proving its password, without email

- Status: implemented 8 December 2026 on the owner's instruction for release 0.3.0 (commit `b570a4e`). Changes the "first PIN needs an emailed code" and "owners only" parts of ADR-081 for accounts that still have a password. Email recovery is unchanged.
- `POST /me/pin/migrate`: password session, password typed again, any mobile role. The registered number is kept; a number is accepted only when there is none. No email is sent and nothing is marked verified.
- The same token becomes a PIN session of the company on screen, so offline work on the phone is not disturbed. The phone counts as confirmed for an owner; other phones still need the emailed code.
- No password-based PIN recovery, master PIN or default PIN. A migrated owner with an unverified email cannot reset a forgotten PIN until the email is verified through a working mail service.

## ADR-085 — PIN only on mobile; recovery by a temporary PIN from an operator

- Status: implemented 9 December 2026 on the owner's final authentication decision; commit `675e77a`. Supersedes the mobile screens of ADR-084 (its API stays for app 0.3.0).
- Mobile signs in with mobile number + 6-digit PIN only. Super Admin sign-in is unchanged.
- A super admin (re-authenticated) or the server console issues a temporary PIN for one membership: hashed with the PIN pepper, single use, 30 minutes, five wrong tries. Its session may only set the person's own PIN. No emailed code is asked: the operator verified the person. Nothing is marked verified.
- No master or default PIN. An existing PIN is never shown.
- Forgot PIN takes the registered email and sends only to a verified one.
- Old sign-in is retired by `AUTH_LEGACY_PASSWORD=false` and `AUTH_LEGACY_PIN=false` after the client is activated, not by deploying.
- A company's activity log names an operator as "TransportPro"; the Super Admin history names the administrator.

## ADR-086 — A partner's owner access is the one company membership

- Status: implemented 9 December 2026 (UAT-015), uncommitted.
- `partners.membership_id` points at the membership. No second account, credential or sign-in path: enrollment, PIN, removal and last-owner rules are those of Team and access.
- An account is reused only when its number (and email, if given) match. A staff or driver member becomes an owner only by an explicit role change.
- While access is on, the login's mobile and email are shown on the partner and cannot be changed through it, because editing them would let another owner take the account. The name is copied to the login unless the account is also used in another company.
- A partner with owner access cannot be archived. Removing access keeps the link, the partner and all financial records.

