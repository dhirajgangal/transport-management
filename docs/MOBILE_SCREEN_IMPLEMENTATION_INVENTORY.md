# Mobile screen implementation inventory

Status on 2026-11-27. Native visual approval is pending. A1.2 proved that the owner can open Drivers, Diesel, Expenses, Parties, Fuel pumps, Partners, Vehicle types, Expense categories, Locations, Routes, Materials, Document expiry, and the Finance explanation from the visible control. That is navigation evidence, not visual approval and not a completed functional pass of every form. See `docs/mobile-audit/NATIVE_NAVIGATION_MATRIX.md`.

| Route | Screen | Roles | API |
|-------|--------|-------|-----|
| `/(app)/home` | Owner dashboard | Owner stats; staff and driver see their modules | `GET /vehicles`, `GET /dashboard/operations`, `GET /subscription/current` |
| `/(app)/vehicles` | Vehicle list | Owner, staff; driver sees assigned vehicles only | `GET /vehicles` |
| `/(app)/vehicles/new` | Add vehicle | Owner, staff with `masters.manage` | `POST /vehicles` |
| `/(app)/vehicles/[id]` | Vehicle detail | Same read rule as the list | show, assignments, documents, partnerships |
| `/(app)/vehicles/[id]/edit` | Edit vehicle | Owner, staff | `PATCH /vehicles/{id}` |
| `/(app)/drivers` | Driver list | Owner, staff; driver sees own profile | `GET /drivers` |
| `/(app)/drivers/new` | Add driver | Owner, staff | `POST /drivers` |
| `/(app)/drivers/[id]` | Driver detail | Same read rule | show, rates, documents, create-login |
| `/(app)/drivers/[id]/edit` | Edit driver | Owner, staff | `PATCH /drivers/{id}` |
| `/(app)/parties` | Party list and form routes | Owner, staff. Drivers are denied | `/parties` |
| `/(app)/fuel` | Fuel pump list, form, rates | Owner, staff; drivers may read pumps | `/fuel-pumps` |
| `/(app)/partners` | Partner list and form | Owner, staff. Drivers are denied | `/partners` |
| `/(app)/masters/vehicle-types` | Vehicle types | Owner, staff | `/vehicle-types` |
| `/(app)/masters/expense-categories` | Expense categories | Owner, staff | `/expense-categories` |
| `/(app)/masters/locations` | Locations | Owner, staff | `/locations` |
| `/(app)/masters/routes` | Routes | Owner, staff | `/routes` |
| `/(app)/masters/materials` | Materials | Owner, staff | `/materials` |
| `/(app)/masters/expirations` | Document expiry | Signed-in company member, scoped by the API | `GET /documents/expirations` |
| `/(app)/trips` | Trip list | Owner, staff, and driver. Drivers are scoped by the API | `GET /trips` |
| `/(app)/trips/new` | Create trip | `trips.manage` | `POST /trips` |
| `/(app)/trips/[id]` | Trip detail, loads, lifecycle, mileage, quote, advances, report | Read trips. Commercial and profit sections follow those permissions | `GET /trips/{id}` and the related trip routes |
| `/(app)/trips/[id]/edit` | Edit permitted fields | `trips.manage`, not verified or cancelled | `PATCH /trips/{id}` |
| `/(app)/diesel` | Diesel list | Diesel manage or own | `GET /diesel-entries` |
| `/(app)/diesel/new` | Diesel entry | Same | `POST /diesel-entries` or `POST /driver/diesel-entries`, `POST /attachments` |
| `/(app)/diesel/[id]` | Diesel detail | Same read rule | `GET /diesel-entries/{id}` |
| `/(app)/expenses` | Trip expense list | Expense manage or own | `GET /trip-expenses` |
| `/(app)/expenses/new` | Trip expense entry | Same | `POST /trip-expenses` or `POST /driver/trip-expenses` |
| `/(app)/expenses/[id]` | Trip expense detail | Same read rule. A driver cannot open another driver's trip expense | `GET /trip-expenses/{id}` |
| `/(app)/accounts` | Accounts home | Owner and staff with `accounting.read`. Drivers are denied | Receivables, payables, and unallocated reports |
| `/(app)/accounts/chart` | Chart of accounts | `accounting.read` | `GET /accounting/accounts` |
| `/(app)/accounts/journals` | Journal list | `accounting.read` | `GET /accounting/journal-entries` |
| `/(app)/accounts/periods` | Period list | `accounting.read` | `GET /accounting/periods` |
| `/(app)/accounts/payments` | Payment accounts | `accounting.read` | `GET /accounting/payment-accounts` |
| `/(app)/accounts/party` | Party ledger | Accounting read or party ledger manage | `GET /accounting/parties/{id}/ledger` |
| `/(app)/accounts/pump` | Pump ledger | Accounting read or pump ledger manage | `GET /accounting/fuel-pumps/{id}/ledger` |
| `/(app)/accounts/receipts` | Party receipts | Accounting read; create needs party ledger manage | `GET` and `POST /accounting/party-receipts` |
| `/(app)/accounts/pump-payments` | Pump payments | Accounting read; create needs pump ledger manage | `GET` and `POST /accounting/pump-payments` |
| `/(app)/accounts/entry` | Financial entry | Permission depends on the form kind | Receipt, payment, transfer, loan, EMI, salary payment, cash credit drawdown, repayment, interest, capital, fixed draft, FASTag, recharge, toll, aggregate, refund, compensation |
| `/(app)/accounts/loans` | Vehicle loans | `loans.read` or `loans.manage` | `GET /accounting/vehicle-loans` |
| `/(app)/accounts/cash-credit` | Cash credit facilities | `cash_credit.read` or manage | `GET /accounting/cash-credit-facilities` |
| `/(app)/accounts/capital` | Partner capital | `capital.read` or manage | `GET /accounting/partner-capital-accounts` |
| `/(app)/accounts/acquisitions` | Vehicle acquisitions | Capital read or accounting read | `GET /accounting/vehicle-acquisitions` |
| `/(app)/accounts/fastag` | FASTag wallets | `fastag.read` or manage | `GET /accounting/fastag-accounts` |
| `/(app)/accounts/fastag-imports` | Statement imports | `fastag.import` | `GET` and `POST /accounting/fastag/statement-imports` |
| `/(app)/accounts/fastag-reconciliation` | Staged reconciliation rows | `fastag.read` or manage | `GET /accounting/fastag/reconciliation` |
| `/(app)/accounts/fixed` | Draft vehicle fixed expenses | `expenses.post` to list. Staff with `expenses.enter` open the draft form | `GET /accounting/vehicle-fixed-expenses`, `POST .../enter` |
| `/(app)/accounts/compensation` | Compensation entries | `driver_salary.read` or `driver_compensation.manage` | `GET /trips/{id}/compensation-entries`, accrue when manage is present |
| `/(app)/accounts/settlement` | Advance settlement | `trips.commercial.read` | `GET /trips/{id}/advance-settlement` |
| `/(app)/accounts/statement/[kind]/[id]` | Payment, FASTag, or capital statement | The parent list permission | The matching statement route |

Archive uses `DELETE` on the master resource. Vehicle restore uses `POST /vehicles/{id}/restore`. Document download uses `GET /attachments/{id}/download` with the bearer token.

Dropdowns come from `GET /masters/dropdowns`. Identifiers are not hardcoded.
