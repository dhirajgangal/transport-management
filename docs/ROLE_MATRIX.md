# TransportPro — Role & field matrix

Legend: **F** full, **R** read, **W** write/create/update, **N** none, **O** own-scope only.

## Platform roles

| Capability | Platform Super Admin | Platform Support |
|------------|----------------------|------------------|
| SaaS companies lifecycle | F | R (limited) |
| Plans / subscriptions / SaaS billing | F | R |
| Complimentary / lifetime free access (grant, extend, change, revoke, convert) | F | R |
| Platform users / roles | F | N |
| Aggregate fleet/trip KPIs | R (aggregated) | R (aggregated) |
| Tenant financial ledgers | N by default | Time-limited audited break-glass only |
| Support tickets | F | F |
| System settings | F | N |

Enforced on the server (ADR-058): `/platform` writes are read-only for `support`, except support tickets and marking platform notifications read. A platform account without a role is refused. Sign-in, sign-out, MFA and personal preferences are outside this restriction.

Platform users, invitations and sessions (ADR-059) are super admin only, reads included. Invitation acceptance is public and needs the emailed token. MFA is mandatory for both platform roles (ADR-060). Both roles manage their own password, authenticator and recovery codes. Only super admins change roles or reset another operator's MFA (ADR-061, ADR-062). `GET /platform/roles` presents this matrix.

## Tenant roles

| Module / field | Owner | Office staff | Driver |
|----------------|-------|--------------|--------|
| Company settings | F | R (limited) | N |
| Company activity log and record history (`company.activity.read`) | R | **N** | **N** |
| Team / memberships (member list, role change and removal are owner only; anyone may accept their own invitation) | F | N for member list | N |
| Vehicles | F | F | O read assigned |
| Vehicle documents | F | F | O read assigned |
| Drivers | F | F | O profile |
| Parties | F | F | N |
| Pumps & rates | F | F | R pump list for entry |
| Partners & ownership % | F | R | N |
| Partner owner login (see, enable, remove) | F (`company.team.manage`) | N | N |
| Create/assign trips | F | F | N |
| Trip status updates | F | F | O assigned |
| Trip freight / advances (commercial) | F | F | **N** |
| Trip route/material/status | F | F | O |
| Diesel entry | F | F | O |
| Trip expenses (operational amounts) | F | F | O (own entries) |
| Party ledger / balances | F | F | **N** |
| Collections / payments | F | F | N |
| Pump ledger / payables | F | F | **N** |
| Driver advances / salary | F | Limited per permission | O read own if approved |
| Fixed / office expenses | F | Limited | N |
| Maintenance / tyres | F | F | N |
| Trip/vehicle profit reports | F | N (default) | **N** |
| Partner distribution | F | **N** | **N** |
| Month lock / reopen | F | N | N |
| Chart of accounts / journals / reconciliation (4A) | F (`accounting.*`) | R (`accounting.read`) | **N** |
| Journal reverse | F | N | **N** |
| Payment accounts (cash/bank config) | F | R | **N** |
| Party receipts / allocations (4B) | F (`ledger.party.manage`) | F | **N** |
| Pump payments / diesel post (4B) | F (`ledger.pump.manage`) | F | **N** |
| Explicit freight recognize (4B) | F (`accounting.manage`) | N | **N** |
| AR/AP reports & ageing (4B) | F | R | **N** |
| Partner capital / current / acquisitions (4C) | F (`capital.manage`) | R (`capital.read`) | **N** |
| Subscription / plan usage | F | R | N |
| GPS (if enabled) | F | F | O consent |

## Field-level driver restrictions (mandatory)

Drivers must **not** receive in any API resource:

- `freight_amount`, party receivable balances, pump payable balances
- trip/vehicle/partner **profit** or distribution figures
- other vehicles’ identifiers beyond explicitly assigned vehicle
- company-wide analytics

Allowed examples: assigned trip status fields, diesel litres/rate/amount for own entry, own expense categories/amounts, own profile, own salary/advance/compensation only as currently enforced (BR-11 resolved, ADR-071; no wider access and no earnings calculation).

## Permission slugs (Phase 1 registry)

Canonical map: `App\Domain\Tenancy\Services\RolePermissionRegistry` (seeded into `permissions` / `role_permissions`).

| Role | Notable permissions |
|------|---------------------|
| Owner | `company.activity.read`, `company.settings.manage`, `company.team.manage`, `trips.commercial.read`, `reports.profit.read`, `reports.read`, `reports.export`, `partners.distribute`, `period.lock`, `accounting.close`, `accounting.review`, `accounting.reopen` |
| Office staff | Masters/trips/diesel/expenses/ledgers/`reports.read`; **no** profit distribution / period lock / `reports.export` / close |
| Driver | `trips.read.own`, `trips.status.update.own`, `diesel.manage.own`, `expenses.manage.own`, `masters.pumps.read`, `masters.vehicles.read.own`, `masters.drivers.read.own`, `masters.documents.read.own` |

## Proposed permissions (Phase 3.1B / 4 — not seeded yet)

| Permission (proposed) | Owner | Office staff | Driver |
|-----------------------|-------|--------------|--------|
| `trips.loads.manage` | F | F | Own assigned trip loads only (optional freight write ADR-033) |
| `vehicle_groups.manage` | F | R/W limited | N |
| `driver_compensation.manage` | F | F | Own trip entries only |
| Driver expense repeats | F | F | Own trips; same category unlimited |
| `ledgers.party.manage` | F | F | N |
| `ledgers.pump.manage` | F | F | N |
| `payments.allocate` | F | F | N |
| `capital.manage` | F | N | N |
| `distribution.schemes.read` | F | Limited (via accounting.read) | N |
| `distribution.schemes.manage` | F | N | N |
| `distribution.runs.finalize` | F | N | N |
| `loans.read` / `loans.manage` | F | R / N | N |
| `fastag.read` / `fastag.manage` / `fastag.import` / `fastag.reconcile` | F | R+import / N manage+reconcile | N |
| `driver_salary.read` / `driver_salary.manage` | F | R / N | Own ledger only if permitted |
| `driver_advances.read` / `manage` / `driver_settlements.manage` | F | R / N | Own operational advances only |
| `period.lock` | F (exists) | N | N |
| `reports.read` | F | F (Phase 4F) | N |
| `reports.export` | F | N | N |
| `accounting.close` / `accounting.review` | F | N | N |
| `accounting.reopen` | F (reserved; reopen blocked) | N | N |
| `import.preview` | F (Phase 4G) | F (Phase 4G) | N |
| `import.approve_post` | F (Phase 4G) | N | N |
| `import.operational_commit` | F (Phase 4G.1) | N | N |
| `cash_credit.read` | F (Phase 4G.1) | F (Phase 4G.1) | N |
| `cash_credit.manage` | F (Phase 4G.1) | N | N |
| `online_toll.manage` | F (Phase 4G.1) | N | N |
| `expenses.enter` | F (Phase 4G.1) | F (Phase 4G.1) | N |
| `expenses.post` | F (Phase 4G.1) | N | N |
| `reports.financial.read` | F | Limited | N |
| Sync device register/revoke (own) | F (Phase 5) | F (Phase 5) | F (Phase 5) |
| Sync bootstrap/pull (role-scoped) | F (Phase 5) | F (Phase 5) | F (assigned only; no commercial) |
| Sync push allowlisted ops | F (Phase 5) | F (per existing op perms) | F (assigned trips / approved ops only) |
| Sync journals / settle / close / distribute | N | N | N |
| `subscription.read` | F (Phase 6) | F (Phase 6) | N |
| `subscription.manage` (trial/checkout/renew) | F (Phase 6) | N | N |
| Platform SaaS plan/billing admin | Platform only | — | — |
| `gps.read` / `gps.history` / `gps.manage` | F (Phase 6.1) | N (no auto GPS for staff) | N |
| `gps.track` (consent/session/ingest own) | F (Phase 6.1) | N | F (Phase 6.1 own session only) |
| Platform unrestricted tenant GPS history | N by default | — | — |
| `fastag.read` / `fastag.manage` / `fastag.import` / `fastag.reconcile` | F | read+import / N manage+reconcile | N |
| FASTag bank credentials / shared wallet balances (driver) | — | — | N |
| Platform unrestricted tenant FASTag credentials | N by default | — | — |
| Trip fuel readings (opening/closing tank) | F (Phase 6.3) | F (Phase 6.3) | Own assigned trip only |
| Trip mileage preview / calculate / snapshot | F (Phase 6.3) | F (Phase 6.3) | Own assigned trip result view only (no company-wide reports) |
| Vehicle mileage settings | F (Phase 6.3) | N | N |
| Vehicle / monthly / yearly / driver mileage reports + warnings | F (`reports.read` / `reports.profit.read`) | F (`reports.read`) | N |
| Fleet mileage `GET /mileage-reports/fleet` | F (`reports.read`) | F (`reports.read`) | N |
| Fuel tank movement list `GET /fuel-tank-movements` | F (`diesel.manage` or `trips.manage`) | F | N |
| Compensation rate list `GET /driver-compensation/rates` | F (`trips.manage`) | F (`trips.manage`) | Own rows plus company defaults only |
| Vehicle expense approval list `GET /accounting/vehicle-fixed-expenses` | F (`expenses.post`) | N (`expenses.enter` can draft, cannot list) | N |
| FASTag reversal | N until B-02 is decided | N | N |
| Mileage endpoints exposing profit / other drivers / financials | — | — | N |

Platform Super Admin / Support: tenant ledgers, GPS history, and FASTag credentials **N by default** (unchanged; any future support access must be explicit, time-limited, audited).

## Enforcement

- Laravel Policies + API Resources (hide fields).
- `FieldVisibility` strips driver-hidden commercial keys.
- Query scopes by assignment for drivers (Phase 2+).
- `EnsureTenantContext` + `BelongsToCompany` fail closed.
- UI hiding alone is insufficient.

Driver operational access requires an active linked profile in the verified company. Drivers read trip expenses they created on trips assigned to them. Drivers read their own attributed diesel entries for fills during a verified vehicle assignment, including after the assignment ends. Trip-linked diesel also requires a matching trip and vehicle. New entries and edits require current authorization. Historical diesel remains read-only. [Current enforcement](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

File uploads that name a record (`POST /attachments`, `POST /sync/attachments`) are limited to the active company. Drivers may name only a trip assigned to them, or a diesel entry or trip expense they may currently edit; never a vehicle expense.

## PIN sign-in (8 December 2026)

- Every mobile user signs in with mobile number and 6-digit PIN (UAT-017, ADR-081). Owner PINs are chosen by the owner only; staff and driver PINs by the company.
- Adding, removing or changing an owner needs the acting owner's PIN again. All owners of a company have the same owner permissions and subscription.
- Member PINs follow the existing team permissions. Driver PINs may be set, reset or removed by anyone but a driver who can manage driver records.
- A PIN session works only in the company that gave the PIN and gains no permission.
- App login on the driver form or details card (enable, change PIN, disable, moving the login to a new mobile number) follows the same rule: users who can manage driver records, never a driver. Unrelated driver edits need no login permission and leave the login unchanged.
- Office staff see a posted diesel entry with money fields read-only ("Edit Note / Photo"); only `accounting.reverse` or `accounting.manage` correct its figures.

## Posted diesel correction (8 December 2026)

- Needs `accounting.reverse` or `accounting.manage` (owner by default). Office staff see the figures read-only and may still change odometer, notes and photo. Drivers cannot edit a verified entry.
- Diesel bill rate (UAT-013): anyone who may enter diesel types the rate on the bill. Saving it to the pump's rate history needs `masters.manage` (owner, and staff with that permission); drivers cannot.

## Operator PIN management (9 December 2026)

- Platform **super admin** only, with password (and MFA code when enrolled) per change: view a company's mobile users, issue a temporary PIN, enable or disable login, revoke sessions. Support is refused. No business or financial data is exposed.
- Server console `pin:temporary` uses the same service.
- Owners keep setting staff and driver PINs; no owner can set another owner's PIN.
