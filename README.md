# TransportPro

Commercial multi-tenant Transport Management SaaS for Indian truck fleet owners.

It replaces the current manual process, where each vehicle's month is kept in a separate hand-filled Excel sheet. It brings trips, diesel, party dues, pump credit and partner profit sharing into one system that owners, office staff and drivers can all use.

Original requirement: [`Transport_software_requirement.pdf`](Transport_software_requirement.pdf) (Gujarati, based on vehicle GJ-14-AT-9510, September 2025). Full requirement summary: [`docs/REQUIREMENTS.md`](docs/REQUIREMENTS.md).

## Problems it solves

| Today (Excel) | TransportPro |
|---------------|--------------|
| No odometer reading, so mileage (km/L) is unknown | Odometer on every diesel fill; mileage and cost-per-km reports |
| One file per vehicle per month | All vehicles and months in one database; fleet comparison |
| Party balances totalled by hand | Party ledger updates automatically from trips and receipts |
| Trip costs mixed with EMI, salary and insurance | Trip expenses kept separate from fixed monthly expenses |
| Single computer, no driver entry from the road | Cloud data, mobile app, offline entry with later sync |

## Users and access

| Role | Can do |
|------|--------|
| Owner (માલિક) | Everything: masters, all reports, partner distribution, month lock |
| Office staff | Trip and diesel entry, party collections, bills. No profit distribution |
| Driver | Own vehicle's trips, diesel and expenses only. Never sees freight totals, profit, party/pump balances or other vehicles |
| Platform admin | Manages SaaS companies, plans, billing and support. No unrestricted access to company books |

Access rules are enforced by the API, not only hidden in the UI. Details: [`docs/ROLE_MATRIX.md`](docs/ROLE_MATRIX.md).

## Main modules

- **Masters:** vehicles (insurance, fitness, permit, PUC expiry; owned or rented), drivers, parties, pumps (multiple credit accounts with rate history), partners (ownership % per vehicle)
- **Trips:** one parent round trip can carry several freight loads; shared diesel and expenses count once
- **Diesel:** pump, litres, rate from pump, odometer, full tank or not, credit or cash, bill photo. A lower odometer reading than the previous one is rejected
- **Expenses:** trip expenses (toll, parking, hamali) and fixed vehicle expenses (EMI, salary, insurance)
- **Accounting:** chart of accounts, journals, party and pump ledgers, receipts, payments, driver advances (સિલક) and compensation, loans, FASTag
- **Reports:** diesel average, cost per km, trip profit, party dues with ageing, pump dues, partner statement, vehicle comparison, document expiry alerts (30 days ahead)
- **SaaS:** companies, subscription plans and limits, Super Admin portal

## Daily workflow

1. Office creates a trip. It appears in the driver's app.
2. Driver records diesel and road expenses during the trip.
3. On completion the system calculates trip profit and adds any unpaid freight to the party's balance. Receipts reduce it.
4. At month end: freight − diesel − trip expenses − salary − EMI = profit.
5. Profit is split between partners by their percentage, and the month is locked.

Steps 4 and 5 (monthly closing and partner distribution posting) are not started yet. See [Status](#status).

## Business rules that always apply

- Each company's data is isolated by `company_id`. Company context comes from verified membership, never from request headers.
- Money uses `DECIMAL` storage and decimal-safe maths. API amounts are strings. Currency is INR.
- Posted entries are never edited or deleted. Corrections use reversals or adjustments, with who and when recorded.
- Revenue ≠ cash received, fuel purchase ≠ pump payment, driver advance ≠ salary, EMI principal ≠ interest.
- A driver advance (સિલક) is not an expense and does not reduce trip profit.
- A locked month can only change after an audited owner reopen.
- Financial rules that are not confirmed must not be invented. Open questions go in [`docs/BLOCKERS.md`](docs/BLOCKERS.md) and [`docs/BUSINESS_RULES.md`](docs/BUSINESS_RULES.md).
- Languages: English, Hindi, Gujarati. Timestamps are UTC; business dates default to `Asia/Kolkata`.

## Open client questions

These block final acceptance of the related features:

- **₹10,750 profit gap** in the September 2025 sample: 1,01,500 − 38,700 − 42,091 = 20,709, but the sheet states 9,959. Do not hardcode a fix (B-01).
- Final monthly profit formula and which expenses count as trip cost vs monthly cost (B-02).
- Partner rounding, losses and mid-month share changes (B-03, B-08).
- Payment rules for rented vehicles (BR-06, BR-16).
- Original monthly sheet template for PDF/Excel export (B-04).

Full list: [`docs/BLOCKERS.md`](docs/BLOCKERS.md) and [`docs/ACCOUNTING_DECISION_REGISTER.md`](docs/ACCOUNTING_DECISION_REGISTER.md).

## Stack

| Layer | Technology | Folder |
|-------|------------|--------|
| API (source of all business and financial logic) | Laravel 13, PHP 8.4, MySQL 8.4 InnoDB, Sanctum | `backend/` |
| Super Admin web | React + TypeScript + Vite | `super-admin/` |
| Mobile (owner, staff, driver) | React Native + Expo SDK 58 + TypeScript | `mobile/` |
| Shared API types | Generated from OpenAPI | `packages/api-contract/` |

The API is versioned at `/api/v1`. [`docs/openapi.yaml`](docs/openapi.yaml) is the contract for both clients.

## Repository layout

```
backend/                            Laravel REST API
super-admin/                        React Super Admin portal
mobile/                             Expo mobile app
packages/api-contract/              TypeScript types generated from OpenAPI
docs/                               Requirements, architecture, OpenAPI, progress, decisions
postman/                            Postman collection and local environment
scripts/                            Repository helper scripts
TransportPro_Mobile_UI_V2_1/        Primary mobile design kit (read-only)
TransportPro_Super_Admin_UI_V2_1/   Primary Super Admin design kit (read-only)
TransportPro_UI_Kit/, TransportPro_Mobile_UI_V2/, TransportPro_Super_Admin_UI_Kit/
                                    Older design references (read-only)
01_Laravel_API_Super_Admin_Cursor_Prompt.md   Master prompt for API and Super Admin
02_React_Native_Mobile_Cursor_Prompt.md       Master prompt for mobile
Transport_software_requirement.pdf            Original Gujarati requirement
```

Design kits are visual references only. Their sample figures are not real data, and driver earnings shown in mockups are not approved for production.

## Local setup

Commands below are shown for Windows + WAMP, where the project was first set up. On macOS or Linux use the same commands with `/` paths and `cp` instead of `copy`.

### Databases

| Database | Use |
|----------|-----|
| `transportpro` | Local development. Do not run `migrate:fresh`, `db:wipe` or other destructive commands on it without approval |
| `transportpro_testing` | Automated tests only. PHPUnit erases its data |

Force InnoDB (`DB_ENGINE=InnoDB`), because WAMP MySQL may default to MyISAM.

### Backend

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Health check: <http://127.0.0.1:8000/api/v1/health>

For the mobile emulator or a phone, run `php artisan serve --host=0.0.0.0 --port=8000`.

### Super Admin

```powershell
cd super-admin
npm install
npm run generate:api
npm run dev
```

Needs the API at `http://127.0.0.1:8000`. Details: [`docs/SUPER_ADMIN_SETUP.md`](docs/SUPER_ADMIN_SETUP.md).

### Mobile

```powershell
cd mobile
npm install
copy .env.example .env
npx expo start
```

Set `EXPO_PUBLIC_API_BASE_URL` in `mobile/.env`:

| Client | Base URL |
|--------|----------|
| Android emulator | `http://10.0.2.2:8000/api/v1` |
| Physical device | `http://<your-computer-LAN-address>:8000/api/v1` |
| iOS simulator (Mac) | `http://127.0.0.1:8000/api/v1` |

Expo SDK 58 asks for Node 22.13 or newer. Details: [`mobile/README.md`](mobile/README.md).

## Quality checks

| App | Commands |
|-----|----------|
| Backend (`backend/`) | `composer lint` · `composer analyse` · `composer test` |
| Super Admin (`super-admin/`) | `npm run typecheck` · `npm run lint` · `npm test` · `npm run build` · `npm run test:e2e` |
| Mobile (`mobile/`) | `npm run typecheck` · `npm run lint` · `npm test` |

Record only tests that were actually run, with real results, in the progress docs.

## Status

As of 28 November 2026. The live tracker is [`docs/API_PROGRESS.md`](docs/API_PROGRESS.md), [`docs/MOBILE_PROGRESS.md`](docs/MOBILE_PROGRESS.md) and [`docs/DEVELOPMENT_ROADMAP.md`](docs/DEVELOPMENT_ROADMAP.md).

| Area | State |
|------|-------|
| Backend phases 0–6.3 (masters, trips, diesel, accounting 4A–4G.1, offline sync, subscriptions, GPS backend, FASTag, fuel mileage) | Done |
| Super Admin phases 7, 8A, 8C | Done at gate. 8B at approval gate. Eleven signed-in screenshots unapproved |
| Phase 9 mobile API handoff | At approval gate |
| Mobile phases 1–5 | At approval gates. Native visual approval pending |
| Mobile audit corrections | A2.3 transfer replay fix awaiting human review |
| Monthly closing, partner distribution posting | Not started. Needs explicit approval |
| Mobile Phase 6, mobile GPS, live payment provider, live bank FASTag APIs | Not started. Needs explicit approval |
| Encrypted offline SQLite | Not verified in Expo Go |

## Working rules

- API first: build a screen only after its API phase passes its gate.
- One phase at a time. Do not start the next phase without instruction.
- Read `docs/API_PROGRESS.md`, `docs/DECISIONS.md` and `docs/BLOCKERS.md` before continuing work.
- Keep the docs contract updated with each change: OpenAPI, `API.md`, `API_CHANGELOG.md`, `ROLE_MATRIX.md`, `DATABASE.md`, `BUSINESS_RULES.md`, progress, decisions and blockers.
- UI changes must be compared against the V2.1 design PNGs. New visual baselines need human approval. See [`docs/UI_DESIGN_FREEZE.md`](docs/UI_DESIGN_FREEZE.md).
- Never commit `.env` files, secrets, or customer workbooks (`references/` is gitignored).

Full agent and contributor rules: [`AGENTS.md`](AGENTS.md) and `.cursor/rules/`.

Company Owner	demo.owner@transportpro.local	9000003101
Office Staff	demo.staff@transportpro.local	9000003102
Driver	demo.driver@transportpro.local	9000003103
