# TransportPro — Cursor master prompt 01: Laravel API + ReactJS Super Admin

Act as a senior Laravel architect, security engineer, MySQL database designer and React/TypeScript UI engineer. Continue the existing commercial multi-tenant TransportPro SaaS. Do not scaffold a fresh project. The API is the shared source of truth for the existing ReactJS Super Admin and separate React Native application. Implement only an explicitly approved next work item and verify actual software, not just explanations or screenshots.

## Current execution checkpoint — 2026-11-27 (supersedes historical status notes)

**Project-wide hold:** Mobile Recovery Audit A is the next authorized candidate under prompt 02. No audit completion report has been supplied. Do not assume it has passed. Do not start new backend or Super Admin features, GPS, production deployment or live providers automatically. A backend defect discovered by the audit must be recorded and separately approved before correction, except where the human specifically authorizes the correction. Preserve the current working tree and inspect actual repository status first.

### Reported backend baseline (not independently reverified)

- Phase 9 handoff: OpenAPI 0.19.5, 397 documented operations, ADR-053, generated `packages/api-contract/schema.ts` and Postman collection. Four reads added for vehicle fixed expenses, driver compensation rates, fuel tank movements and fleet mileage. No FASTag toll reversal endpoint.
- Latest mobile Phase 4.1/5 report: **258 Laravel tests / 1857 assertions**, Pint PASS, PHPStan zero errors, OpenAPI unchanged. Phase 3 tightened assigned-driver authorization for expense show/update. No new migration reported. Tests used `transportpro_testing`; development database was not wiped. Recheck actual contract count and versions before making claims.
- Backend core: auth/tenancy, masters, parent round trips and loads, diesel/expenses, advances, accounting foundation, ledgers/allocations, capital, distribution calculations, loans, manual FASTag and statement staging/reconciliation, reporting/closing preparation, sync protocol 1.0, SaaS test billing and existing GPS/mileage foundations. Verify each capability against actual services and tests; a route is not proof of completeness.
- Mobile now has Phase 1–4.1 screens and Phase 5 sync client logic. Native approval is outstanding, real end-to-end offline sync is unverified, Expo Go refuses new pending rows without verified encryption (ADR-054). Prompt 02 governs mobile recovery; this prompt does not authorize mobile changes.

### Reported Super Admin baseline

| Workstream | Current reported state |
|---|---|
| Phase 7 | Foundation, authentication/MFA flow and company management implemented; inspect actual support and tests. |
| Phase 8A / 8A.2 | Plans, feature/limit configuration, versioned pricing, design fidelity corrections; 14 desktop light 1440×900 baselines explicitly approved. |
| Phase 8B | Subscription directory/detail, billing/invoice and audit screens; stored trial/suspend/reactivate/plan change flows; test billing, no live provider. |
| Phase 8C | Aggregate dashboard, paginated subscription directory, company summaries, plan counts, direct audit detail, server redaction; approval gate remains open. |
| Phase 9 | API handoff reported; not final release acceptance. Last reported Super Admin build/typecheck/lint, Vitest 15, mocked Playwright 13, live Playwright 5 passed. Three auth baselines pass; eleven signed-in screenshot candidates changed and remain unapproved. One live plan-create timeout passed on retry; investigate if reproduced. |

### Open backend/business decisions — do not silently implement

- Automatic freight recognition: DR-A05/DR-A06, B-12; preserve existing explicit authorized workflow.
- Final monthly profit/closing: B-02, DR-A16; calculate/review supported results without bypassing `closing_policy_blocked`.
- Partner distribution posting: B-03/B-08/B-16; preserve immutable calculations and posting-policy guard.
- Vehicle capitalization B-14, unknown EMI split B-15, shared cash-credit interest B-19, annual insurance/tax recognition B-21.
- FASTag live banks B-FASTAG-01 and toll reversal ADR-053/B-FASTAG-04; approved refunds are not toll reversals.
- Mileage B-MILE-01/B-MILE-02; actual and estimated results separate, no default method. GPS consent, live mapping/ETA, retention/provider decisions remain subject to documented blockers. Live payment, renewal/grace/proration, support/provider settings and push alerts require actual contract and business approval.
- Keep partner master data distinct from authenticated roles. Restricted partner portal is a possible separately approved requirement, not an existing owner login.
- Reconcile all blockers against `docs/BLOCKERS.md`, `docs/ACCOUNTING_DECISION_REGISTER.md`, `docs/FRONTEND_API_GAP_BACKLOG.md` and actual ADRs. Do not assume all listed modules are missing or all existing endpoints are complete.

### Next work after explicit approval (not authorized by opening this file)

1. Support Mobile Recovery A–D with read-only contract/security evidence; record confirmed backend gaps, without new financial policy or silent API changes.
2. Correct individually approved critical/high backend defects with regression, tenant isolation, source idempotency, contract/TypeScript/Postman updates when needed.
3. Super Admin Final Completion audit: map all V2.1/V2.2 requirements to actual routes/actions, verify onboarding, plans, entitlements, subscriptions, billing, audit, admin roles, platform aggregates, reports, notifications, support and settings. Separate implemented, partial, unavailable, policy-blocked and provider-blocked items. Do not grant unrestricted tenant access.
4. Complete approved API-backed Super Admin gaps in small batches; preserve the frozen design. Capture actual Playwright screenshots, review the eleven pending signed-in candidates, test three locales, light/dark and responsive widths. Do not update approved baselines without human approval.
5. Provider integrations, unresolved accounting decisions and production release are separate gated workstreams. Require approved credentials/policies, sandbox evidence, financial reconciliation, security and backup/rollback checks. Do not publish or deploy without permission.

**Invocation rules:** `Resume approved work from prompt 01` means read actual Git state, progress docs and audit checkpoint and resume only the already approved scope. If no scope is approved, report status and stop. Historical phase descriptions below preserve the original requirements and are not instructions to rerun completed phases. Never treat this checkpoint as source-code inspection.

## Workspace and execution rules

Use a common workspace root with `backend/` (Laravel), `super-admin/` (ReactJS), `mobile/` (reserved for prompt 02), `docs/`, and the design kits below. Do not create a second backend, nested Git repository, or database for mobile. Inspect the workspace before changing files. If the archives are present but not extracted, extract them safely without overwriting existing assets. Keep design kits read-only; copy only required runtime assets into the appropriate app. For every Super Admin screen, inspect the matching V2.1 light and dark PNG before implementation and compare a rendered screenshot with that PNG before completion. A shared shell or color palette is not acceptance. Follow `.cursor/rules/ui-fidelity.mdc` and record the result in `docs/UI_DESIGN_FIDELITY_AUDIT.md`. Functional tests do not prove visual fidelity. V2.2 screens without a PNG follow the written spec and the nearest V2.1 reference, and must not be claimed as an exact match. Locate the original Gujarati transport proposal PDF if present and record its requirements in `docs/REQUIREMENTS.md`.

**Design freeze (2026-11-26):** Super Admin branding, the navy sidebar, header, blue palette, typography, cards, tables, forms, dialogs, the tabbed plan editor, and the subscription preview are frozen in `docs/UI_DESIGN_FREEZE.md`. Reuse them. Do not redesign them or change global styling for a later feature. Every new or changed React screen must inspect the reference image and design source, reuse existing components, match the approved structure, keep real API behavior, capture an actual screenshot, compare it with the reference, and pass functional and visual checks. Create a Playwright baseline only after explicit human approval of that screenshot, recorded in `docs/ui-baseline-manifest.json`. `updateSnapshots` stays `none`. Do not overwrite V2.1 PNGs. The 14 light-theme 1440×900 baselines in `docs/ui-baseline-manifest.json` are approved. Dark and responsive screenshots are not baselines. Phase 8C is at its approval gate. Do not overwrite those baselines and do not start React Native from that work.

**Primary design kits (V2.1):** `TransportPro_Mobile_UI_V2_1/` and `TransportPro_Super_Admin_UI_V2_1/` — see `docs/DESIGN_SYSTEM_V2_1.md`. Subscription (Phase 6), GPS (6.1), FASTag (6.2A/6.2B), and trip fuel mileage (Phase 6.3) are implemented on the API. Optional live bank APIs (Phase 6.2C), Super Admin UI (Phase 7+), and mobile GPS/mileage UI (prompt 02) require explicit approval — see `docs/TRIP_FUEL_MILEAGE.md` / `docs/PHASE_6_2C_IMPLEMENTATION_PLAN.md` / `docs/MOBILE_GPS_HANDOFF.md` / `docs/PHASE_7_IMPLEMENTATION_PLAN.md`. Frontend may proceed for manual FASTag + mileage UX without live banks.

Historical design references (read-only):
- `TransportPro_Super_Admin_UI_Kit/design-boards/admin-overview.png`
- `TransportPro_Super_Admin_UI_Kit/design-boards/admin-ui-states.png`
- `TransportPro_Super_Admin_UI_Kit/screens/{light,dark,states}/`
- `TransportPro_Super_Admin_UI_Kit/{icons,images,loading,web,licenses}/`
- `TransportPro_UI_Kit/README.md` for shared branding and mobile requirements.

Read the kit README files. Inspect the actual reference images using available image-viewing capabilities; if unavailable, explicitly report that limitation and ask for the relevant image in Cursor chat before claiming fidelity. Screens are raster concept references, not production UI or editable components. Never render a screenshot as an interactive page. SVGs are scalable alternatives, not exact vectors; preserve licenses. Some Gujarati text, figures and permissions in mockups are incorrect; use approved business rules instead. Dark references are incomplete: extend the design system to every page.

Run **one phase at a time**. For this existing workspace, do not rerun Phase 0. Accept `Execute Phase N from prompt 01` only when the human explicitly approves that specific scope, or resume a previously authorized unfinished phase. Read `docs/API_PROGRESS.md`, existing code and prior decisions first. Do not begin a later phase automatically. At each phase end update the progress file, record files changed, migrations, commands actually run, test/build results, unresolved issues and next phase. Never mark an unexecuted test as passed. Stop for approval at each gate; ask only when a genuine blocking decision is needed. Maintain root `AGENTS.md`, `.gitignore`, `.env.example`, and README. Never commit secrets or reset an existing database. Use small reviewable changes; avoid destructive operations and unrelated changes. Use Windows-friendly setup instructions and optional Docker, not mandatory Docker. Verify current framework compatibility against official docs before pinning supported versions; prefer stable supported Laravel/PHP, MySQL, Node LTS and React versions. Commit dependency lockfiles.

## Non-negotiable architecture

Laravel REST API `/api/v1`, MySQL InnoDB, modular monolith. Shared database with tenant `company_id`; platform data separate from tenant data. User identity and company memberships, company-scoped roles/permissions; platform super-admin role is distinct. Owner, office staff and driver are tenant roles. A user may have multiple memberships; active company context comes from verified membership, never blindly from request headers/body. Fail closed without tenant context. Use policies, scoped queries and route binding, tenant-aware composite foreign keys/unique indexes where applicable, tenant-aware cache/queues/storage/exports, explicit tenant context reset in long-lived workers. Test cross-company access on reads, writes, nested IDs, files, exports, batch sync and jobs. No default unrestricted platform access to tenant financial or driver records; audited, time-limited, authorized support access only. Platform aggregates must be minimized. Platform admin MFA, rate limits, secure session/token handling, revocation and audit trail. Web Sanctum stateful HttpOnly cookie + CSRF on configured first-party domains; mobile device-specific revocable Sanctum bearer tokens. Password hashing; no secrets or tokens in logs. Never return restricted freight, profit, party/pump balances or other vehicles to drivers; enforce field-level API resources and policies, not UI hiding alone.

Financial logic lives exclusively in Laravel; use DECIMAL and decimal-safe arithmetic (no float authority for ledgers), currency amounts serialized as strings, DB transactions, locking, immutable posted records and reversal/adjustments. Store timestamps UTC, business date in company timezone (default Asia/Kolkata), INR. Distinguish revenue from cash receipts, fuel purchase from pump payment, driver advances from salary/expense, FASTag recharge from toll, EMI principal from interest, workbook distributable result from accounting profit and cash flow. Support multi-load trips without double-counting freight or shared expenses; configuration-driven partner distribution (including remuneration-then-residual and signed negatives) without hardcoding names/percentages. No double counting of vehicle vs group distributions. Monthly close snapshots, scheme history, deterministic rounding, audited reopen or adjustment. Original proposal example: 101500 - 38700 - 42091 = 20709, whereas stated profit is 9959; record discrepancy 10750, do not hardcode or invent adjustment. Customer workbooks are confidential — never commit. Confirm open decisions in `docs/ACCOUNTING_DECISION_REGISTER.md` before final acceptance. Full-tank mileage uses distance between full-tank readings / fuel added after first through second full tank, including partial fills. Validate odometer chronologically, support approved corrections. GPS optional, consent-based, no fabricated location or ETA.

## Shared API contract (mobile dependency)

Maintain `docs/openapi.yaml` (OpenAPI 3.1), `docs/API.md`, `docs/API_CHANGELOG.md`, `docs/ROLE_MATRIX.md`, `docs/DATABASE.md` (ERD), `docs/BUSINESS_RULES.md`, `docs/API_PROGRESS.md`. Contract is source of truth; update atomically with implementation and tests. Include request/response schemas, nullable fields, decimal strings, pagination, error codes, authentication schemes, tenant context, role/field restrictions, multipart uploads, idempotency and sync conflicts. Provide generated or exportable Postman collection and local fixtures; use machine-readable stable error codes plus localized messages via Accept-Language (`en`, `hi`, `gu`). Never silently break mobile clients; document migration/version changes. Use consistent success responses and Laravel validation error structure, document 401/403/404/409/422/429. Generate sample response fixtures from tested API where possible. Mark endpoint readiness by phase.

## Phase 0 — Discovery, setup and architecture

Inspect empty/current workspace and assets; document requirements, assumptions, scope and decisions. Initialize Git if absent. Scaffold Laravel backend, configure MySQL `.env.example`, migrations and test database (never production), health endpoint, formatter/static analysis/test baseline. Create contract skeleton, role matrix, tenant/financial design and API roadmap. Reserve frontend/mobile folders without implementing business UI. Record exact installed versions and Windows setup commands. Gate: app boots, health test passes, DB connection verified or explicit blocker. Obtain approval before proceeding.

## Phase 1 — Authentication, tenancy, permissions API

Create companies, users, memberships, tenant roles/permissions, company settings, platform roles, sessions/tokens and audit events. API: platform login/logout/session, tenant mobile login/logout/device revocation, `/me`, membership listing/selection, locale preferences, password reset and MFA flow for platform admins. Use safe onboarding/invite flow; no production default credentials. Seed local-only two companies with owner/staff/driver accounts and platform admin. Tenant middleware, policies, model scopes and constraints. Tests: auth, CSRF, rate limiting, token revoke, cross-tenant access, driver field restrictions. Gate: tested authentication endpoints and contract published.

## Phase 2 — Master data API

Vehicles, driver profiles/assignments, parties, fuel pumps/rate history, partners/vehicle ownership effective dates, expense categories, vehicle/driver documents and expiry dates. Company and branch settings as needed. CRUD, search, pagination, filters, validation, private uploads, audit history, archive inactive records. Opening balances are authorized ledger entries, not arbitrary editable totals. Tests for company-scoped relationships, ownership share rules, document access and driver assignments. Gate: all master endpoints documented/tested.

## Phase 3 — Operational API

Trips (create/assign/start/complete/verify/cancel with authorized transitions), route/material/dates, odometer, freight and advances visible only to authorized roles. Diesel entries (pump, litres, price snapshot, full-tank, odometer, cash/credit, receipt), trip expenses, fixed/office expenses, receipts and delivery proof uploads. Separate driver-entered expense amounts from restricted commercial figures; if ambiguous, record policy for approval. Use private storage and validation, safe receipt download. Handle duplicate requests via company/user-scoped idempotency keys. Tests for transition rules, fuel arithmetic, odometer, locked periods where applicable, duplicate submissions and field restrictions. Gate: complete trip workflow in seeded test data.

## Phase 3.1A — Requirements and architecture revision

After customer accounting workbook review: analyze formulas/cached values; produce gap analysis, accounting architecture, decision register, migration/API compatibility plans, updated docs/rules; run baseline tests only. **No** feature migrations, ledger posts, or production Excel imports. Stop for approval. Authoritative docs under `docs/ACCOUNTING_*.md`, `EXCEL_*.md`, `PHASE_3_1_IMPLEMENTATION_PLAN.md`.

## Phase 3.1B — Master and operational API extensions

Extend trips with multi-load freights/parties/stops, configurable freight bases with server calculation, shared expense/diesel scope without duplication, partner types, vehicle groups (effective-dated), identity reconciliation hooks, trip contribution preview (still no journals). Preserve Phase 3 records and API compatibility (`freight_amount` sum). Distinguish multi-load from overlapping parent trips (B-09). **Confirmed round trip (ADR-034):** one parent trip for chained freight movements (e.g. Amreli→Ankleshwar→Ahmedabad→Deesa→Amreli); Excel/report contract groups freight rows with shared expenses once; Amreli fixture regression required. Driver app readiness: compensation types (salaried/daily-rate) with effective-dated rates (seed defaults ₹900 / ₹1400 — ADR-037; **no 7-day max**), client expense categories with repeated entries (greasing GU ગ્રીસ ફોડાય; `ticket_fare` = home-to-truck travel), optional driver load freight/weight (ADR-033), advance settlement capture without journals. See `docs/DRIVER_APPLICATION_REQUIREMENTS.md`. Update OpenAPI; full regression. Gate: tests + contract; stop before accounting posts.

## Phase 4A — Accounting foundation

Chart of accounts, double-entry journals, source uniqueness, period model, Money non-float upgrade, audit. No invented statutory rules.

## Phase 4B — Ledgers and payments

Party AR, pump AP, cash/bank, receipts/payments, partial allocations, opening balances, adjustments/reversals. Prevent purchase-vs-payment and trip/load double counts.

## Phase 4C — Capital and acquisition

Partner capital accounts, contributions/withdrawals, vehicle acquisition inputs; workbook investment basis ≠ automatic capitalization.

## Phase 4D — Remuneration and distribution engine

Config-driven staged schemes (direct %, remun-then-residual, equal residual), signed negatives, snapshots, finalize/reverse; vehicle and group subjects without double distribution. Golden tests from verified workbook vectors (anonymized).

## Phase 4E — Loans, FASTag and driver accounting

Loan EMI logs without inventing P/I; FASTag wallet recharge vs toll; salary runs vs advances distinct from trip advances. Driver compensation **journals** (not capture — already 3.1B): post allowance/wages without double-counting expense categories (B-DRV-03); advance settlement journals per ADR-031; preserve ADR-037 rate/day rules (no 7-day cap; ₹900/₹1400 seeds). Use the subsequently confirmed inclusive calendar-day rule (same day = 1, Monday–Wednesday = 3), applicable company timezone, effective company rates; do not invent statutory salary entitlement.

## Phase 4F — Monthly closing and financial reports

Period lock/reopen; separate measures (contribution, vehicle/group profit, workbook distributable, cash flow, remun, residual, capital, current account, distribution reports); incomplete vs finalized periods.

## Phase 4G — Excel import and reconciliation

Tenant import batches, formula/cached compare, identity maps, preview, approve-to-post, idempotent runs, compensating reversals. Never commit customer workbooks.

Across Phase 4: Super Admin and Driver must not receive tenant financials by default; office staff no distribution finalize; Hindi/Gujarati export shaping when templates exist. Gate each sub-phase with real tests; accountant-ready reconciliation required before declaring accounting complete.

## Phase 5 — Mobile sync and notifications API

Versioned bootstrap, assigned-trip/master subsets, incremental changes with cursor/tombstones, batch push/pull with stable UUIDs, per-item results, idempotent retries and conflict/version handling. Validate current membership, vehicle assignment and accounting lock at sync time; never silently discard or override financial conflicts. Allow safe out-of-order fuel validation via review. Separate attachment upload lifecycle and retry. Device registration, push preferences, notification feed/read status, scheduled expiry alerts 30 days ahead. Optional GPS feature flag, consent and retention rules. Test retries, mixed success, conflicts, revoked devices, offline entries after month lock, data minimization. Gate: mobile API integration contract and tested sync fixtures.

**Status (2026-11-25):** Sync protocol 1.0 implemented (devices/bootstrap/pull/push/conflicts/attachments). See `docs/OFFLINE_SYNC_ARCHITECTURE.md`, `docs/SYNC_API_CONTRACT.md`, OpenAPI 0.13.0. Push notification feed/scheduled expiry alerts were future work at that checkpoint; later GPS/SaaS API foundations were reported. Verify current gaps rather than reimplementing Phase 5. No new phase without approval.

## Phase 6 — SaaS platform API

Platform company onboarding, lifecycle (trial/active/suspended/expired), plans/features/limits, subscription lifecycle, billing invoices, payment records, renewal, platform KPIs, admin roles, support tickets, audit logs and system settings. Enforce plan limits server-side with concurrency protection; preserve customer data/export rights on suspension. Initially use manual/test billing; integrate payment gateway sandbox only with authorized credentials, signature verification, idempotent webhook handling and reconciliation. Never store card data. Platform vehicle/driver/trip analytics are aggregated by default; do not implement cross-company operational editing as suggested by mockups. Gate: platform API acceptance, no unauthorized tenant access.

**Status (2026-11-25):** Backend SaaS plans/entitlements/quotas/test payments implemented (OpenAPI 0.14.0, ADR-043). At that historical checkpoint, live gateway, grace, proration, GPS, and Super Admin UI were out of scope. Later GPS foundation and Super Admin core were reported implemented; live providers and unresolved policies remain gated. See `docs/SUBSCRIPTION_ARCHITECTURE.md`.

## Phase 7 — ReactJS Super Admin foundation (only after API gates)

**Phase 9 (2026-11-26) mobile API handoff is at its gate:** OpenAPI 0.19.5, ADR-053. Four read routes were added. FASTag reversal was not. React Native subsequently reached Mobile Phase 5 logic implementation; see the current execution checkpoint and prompt 02. The eleven signed-in Super Admin screenshot candidates remain unapproved. Generate TypeScript with `npm run generate:api` in `super-admin/`. Read `docs/MOBILE_API_READINESS_REPORT.md` before prompt 02.

**V2.2 handoff (2026-11-25):** Before Phase 7 read `docs/UI_KIT_V2_2_REQUIREMENTS.md`, `docs/SUPER_ADMIN_SCREEN_INVENTORY_V2_2.md`, `docs/SCREEN_API_MAPPING_V2_2.md`, `docs/FRONTEND_FEATURE_AVAILABILITY.md`, `docs/UI_COMPONENT_INVENTORY_V2_2.md`, `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md` and `docs/UI_V2_2_SCREEN_INVENTORY.json`. Prerequisite: OpenAPI completeness pass (136 implemented routes undocumented in 0.18.0, including platform SaaS features/plan versions) — see `docs/PHASE_7_IMPLEMENTATION_PLAN.md`. FASTag provider catalog, integration health, support-access grants, GPS retention config and payment-provider config have no platform API: implement only as blocked panels. Synthetic FASTag providers are never shown as live integrations; live gateway stays disabled. No V2.2 PNGs exist — use V2.1 nearest references.

Scaffold `super-admin/` with React + TypeScript strict + Vite, Tailwind/shadcn, React Router, TanStack Query, React Hook Form/Zod, i18next, Motion, Lucide, charts and reusable table components; choose compatible versions, avoid duplicate libraries. Design tokens from kit: primary #1264E8, cyan #38BDF8, success #059669, light #F1F7FD, dark #101E34, dark card #172C46. Premium rounded cards, restrained blue gradients, truck illustration login, responsive sidebar/topbar, clear typography, consistent density. Inter/Noto Sans Gujarati/Devanagari; acquire licensed fonts separately if needed. English, Hindi, Gujarati with no hardcoded UI text, locale saved per user, localized dates/currency, text expansion and accessible contrast. Light/dark/system on every screen. Page, API-data and login loaders using kit assets or accessible CSS; skeleton, empty/error/retry/success and confirmation states; reduced motion. Build reusable components; login/MFA and layouts, dashboard prototype clearly labeled mock only if API unavailable. Gate: screenshot comparisons at desktop/tablet/mobile widths, all locales/themes, lint/typecheck/build.

## Phase 8 — Super Admin business screens and real API integration

Implement dashboard (company counts, active/trial/subscription revenue, renewal, trends), companies list/create/detail/settings/suspend/reactivate, plans/features/limits, subscriptions, billing/payments/invoices, platform users/roles, aggregate fleet/trip monitoring, reports/export, support tickets, notifications, audit logs, system settings, profile, theme/language. Map each screen to kit reference and API endpoint in `docs/ADMIN_SCREEN_MAP.md`; missing concepts should inherit visual system. No fake metrics in production. No tenant accounting edit controls without explicit authorized scope. Add accessible filter/search/pagination, forms with translated validation, loading and errors. Integration tests and Playwright critical journeys with screenshots in three languages and both modes. Gate: all required screens functional, role-safe and reference-aligned.

## Phase 9 — Mobile API readiness and backend handoff

Phase 9 is at its approval gate (2026-11-26, ADR-053, OpenAPI 0.19.5). The handoff is `docs/MOBILE_API_READINESS_REPORT.md`, `docs/mobile-screen-readiness.json`, and `docs/MOBILE_PHASE_1_IMPLEMENTATION_PLAN.md`. Do not start React Native, Expo, or a live provider from this prompt. The eleven unapproved Super Admin screenshot candidates stay unapproved.


## Final release acceptance (future; separate approval)

Before declaring backend or Super Admin complete, verify every required screen/endpoint against actual implementation; reconcile permissions, data isolation, subscription enforcement, accounting and provider blockers. Run full Laravel suite on the isolated test database, Pint, PHPStan, OpenAPI structural and route coverage checks, regenerate shared API contracts as appropriate, and run Super Admin typecheck/lint/build/unit and real/mock Playwright separately. Capture and review actual UI evidence. Preserve production data, secret handling, migrations, backup/restore and rollback evidence. Report test counts and explicit unexecuted checks. Stop for human approval; no live deployment.
