# Screen-to-API mapping — UI Kit V2.2

**Status:** Handoff specification only. No frontend code, no new PNG assets.
**Contract:** `docs/openapi.yaml` **0.19.5**. Phase 9 added four read operations. FASTag reversal is still absent. The machine-readable inventory is `docs/mobile-screen-readiness.json`.
**Machine-readable source:** `docs/UI_V2_2_SCREEN_INVENTORY.json`.

## How to read this document

Each screen block lists the identifier, app/role, navigation, whether it is new or updated, endpoints, request and response fields, permissions, entitlements, offline behaviour, states, validation, theme, localization keys and blocked actions.

Endpoint markers:

| Marker | Meaning |
|--------|---------|
| ✅ | Implemented and documented in OpenAPI 0.18.0 |
| ⚠️ | Was implemented but undocumented at the V2.2 handoff. **Documented in OpenAPI 0.19.0.** Use the `operation_id` in the JSON inventory. |
| ⛔ | **No backend route** — action blocked; listed only to show what is missing, not as an existing contract |

Role abbreviations: **O** owner, **S** office staff, **D** driver, **PA** platform admin (Super Admin, MFA session).

## Global rules (apply to every screen unless a block overrides)

**States**
- Loading: skeleton matching layout (cards/rows); page loader from kit `assets/loading/` on first load only; never a spinner over entered form data.
- Empty: shared `empty-state` pattern with module 3D icon and one primary CTA when the role may create.
- Error: shared `error-state`; keep form input; show server `error.code` mapped to a localized message; retry button.
- Success: only after server 2xx. For queued offline writes show **"Saved on device — pending sync"**, never "Saved".
- Access denied (403) → shared `access-denied`; locked period (422 `period_locked`) → shared `period-locked`; feature not entitled (`subscription_feature_unavailable` / plan gate) → `feature-locked` (M22-SH-02).

**Money and quantities**
- API amounts and litres are **strings**. Format with locale-aware INR; never sum with floating point on the client; show server totals.
- `null` means **unknown** → render "—" with a localized "Unknown" label. Never render unknown as `0` or `₹0.00`.

**Theme**
- Light, Dark, System on every screen using V2.1 tokens (primary `#1264E8`, cyan `#38BDF8`, success `#059669`, light bg `#F1F7FD`, dark bg `#101E34`, dark card `#172C46`, error `#DC2626`).
- Status is never colour-only: chips carry text + icon (e.g. "Estimated", "Actual", "Synthetic — test only").
- Charts: both themes need gridline/axis contrast ≥ 3:1; estimated series dashed, actual series solid.

**Localization**
- Keys: `{l10n_prefix}.{element}`; every key in `en`, `hi`, `gu`. Glossary: `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md`.
- Common element suffixes: `.title`, `.subtitle`, `.empty`, `.cta.*`, `.field.*`, `.hint.*`, `.error.*`, `.status.*`, `.badge.*`.

**Offline** (`docs/SYNC_API_CONTRACT.md`)
- Only the `SyncOperationType` allowlist may queue: `trip.create`, `trip.start`, `trip.complete`, `trip.cancel`, `trip_load.create`, `diesel.create`, `trip_expense.create`, `vehicle_expense.enter`, `odometer.create`, `trip_advance.create`.
- Every other write is **online-only**: disable submit offline and show the offline banner. Pending operations remain listed in M22-SH-01 until confirmed, failed with reason, or conflict-resolved — never silently discarded (including on logout/company switch).

**Approval vs posting**
- Entry/preview/review/approve/post/pay are separate actions with separate permissions. A screen must never chain them automatically in one tap.

---

## Mobile — Cash Credit

### M22-CC-01 · Cash Credit accounts · NEW
- **App / roles:** Mobile · O full, S read, D none · **Nav:** Accounting › Cash Credit
- **Endpoints:** ✅ `GET /accounting/cash-credit-facilities`
- **Response:** `cash_credit_facilities[]`: `id, uuid, name, lender_name, facility_reference, vehicle_id, vehicle_group_id, credit_limit, opening_utilized_balance, outstanding_utilized, available_credit, opening_posted, status`
- **Permissions:** `cash_credit.read` or `cash_credit.manage` · **Entitlement:** `cash_credit`
- **Offline:** read cache with "Last synced" stamp; no writes.
- **States:** empty → "No Cash Credit accounts" + Add (O only). Error → retry.
- **Validation:** n/a (read).
- **Theme:** utilization bar `outstanding_utilized / credit_limit` uses primary on light, cyan on dark; over-limit uses error token + text.
- **L10n:** `cashCredit.list.title`, `.field.creditLimit`, `.field.outstanding`, `.field.available`, `.badge.sharedGroup`
- **Blocked:** none. Shared multi-vehicle interest allocation is not shown (B-19).

### M22-CC-02 · Add Cash Credit account · NEW
- **App / roles:** Mobile · O · **Nav:** Cash Credit › Add
- **Endpoints:** ✅ `POST /accounting/cash-credit-facilities`
- **Request:** `name*` (≤160), `lender_name*` (≤160), `facility_reference` (≤120), `vehicle_id`, `vehicle_group_id`, `credit_limit*` (decimal string), `opening_utilized_balance` (decimal string), `opening_balance_date`, `notes` (≤1000)
- **Response:** `cash_credit_facility{…as CC-01}`
- **Permissions:** `cash_credit.manage` · **Entitlement:** `cash_credit`
- **Offline:** online-only.
- **States:** submit button shows inline progress; duplicate-tap guarded; success → navigate to CC-03.
- **Validation:** `credit_limit` > 0, max 2 decimals; opening balance requires date; vehicle **or** group (not both) — mirror server errors.
- **L10n:** `cashCredit.form.field.*`, `cashCredit.form.hint.openingBalance`
- **Blocked:** none.

### M22-CC-03 · Cash Credit statement · NEW
- **App / roles:** Mobile · O full, S read · **Nav:** Cash Credit › Account
- **Endpoints:** ⚠️ `GET /accounting/cash-credit-facilities/{cashCreditFacility}`
- **Response:** `cash_credit_facility{…}`, `transactions[]` (type: drawdown / principal_repayment / interest, amount, transaction_date, journal_entry_id)
- **Permissions:** `cash_credit.read|manage` · **Entitlement:** `cash_credit`
- **Offline:** read cache.
- **States:** empty transactions → "No transactions yet" + Add transaction (O).
- **Theme:** drawdown and interest as debit rows, repayment as credit row; sign shown as text, not colour only.
- **L10n:** `cashCredit.statement.*`, `.txnType.drawdown|principalRepayment|interest`
- **Blocked:** none.

### M22-CC-04 · Drawdown / repayment / interest · NEW
- **App / roles:** Mobile · O · **Nav:** Statement › Add transaction (segmented control: Drawdown | Repayment | Interest)
- **Endpoints:** ✅ `POST …/{id}/drawdowns`, ✅ `POST …/{id}/principal-repayments`, ✅ `POST …/{id}/interest-charges`, ✅ `GET /accounting/payment-accounts`
- **Request (drawdown/repayment):** `amount*`, `transaction_date*`, `payment_account_id*`, `client_uuid` (generate per form open), `notes` (≤500)
- **Request (interest):** `amount*`, `transaction_date*`, `settlement_mode` (`pay_cash` | `charge_to_facility`, default pay_cash), `payment_account_id` (required when pay_cash), `client_uuid`, `notes`
- **Response:** `cash_credit_transaction{id, type, amount, journal_entry_id}`
- **Permissions:** `cash_credit.manage` · **Entitlement:** `cash_credit`
- **Offline:** online-only (posts journals).
- **States:** confirm sheet summarising amount + account before submit; `period_locked` → period-locked state; `payment_account_required` → field error.
- **Validation:** amount > 0; repayment ≤ outstanding is server-enforced — show server message.
- **L10n:** `cashCredit.txn.mode.*`, `.field.settlementMode`, `.hint.chargeToFacility`
- **Blocked:** interest allocation across vehicles for shared facilities (B-19).

## Mobile — Driver compensation, salary, advances

### M22-DC-01 · Daily allowance and wage rates · NEW
- **App / roles:** Mobile · O, S (non-driver) · **Nav:** Drivers › Compensation rates
- **Endpoints:** ⚠️ `POST /driver-compensation/rates`
- **Request:** `compensation_type*` (`salaried_driver` | `daily_rate_driver`), `daily_allowance_amount` (salaried), `daily_wage_amount` (daily-rate), `max_selectable_days` (1–65535, optional), `effective_from*`, `effective_to` (≥ from), `driver_id` (optional: driver-specific override), `notes`
- **Response:** created rate row.
- **Permissions:** trip manager, not driver · **Entitlement:** `drivers.manage`
- **Offline:** online-only.
- **States:** success toast + show effective date range.
- **Validation:** exactly one of allowance/wage according to type; no 7-day cap (ADR-037) — do not add client caps.
- **Display rule:** seed defaults ₹900 (salaried allowance) / ₹1400 (daily wage) come from server data; never hardcode.
- **L10n:** `compensation.rates.field.*`, `.type.salaried|dailyRate`, `.hint.additiveToSalary`
- **Blocked:** rate history list (no GET endpoint). Show the currently applicable rate via quote.

### M22-DC-02 · Driver salary and wage structure · NEW
- **App / roles:** Mobile · O full, S read · **Nav:** Driver detail › Compensation structure
- **Endpoints:** ⚠️ `GET /accounting/drivers/{driver}/salary-history`, ⚠️ `POST /accounting/drivers/{driver}/salary-history`
- **Request:** `compensation_type*`, `monthly_salary_amount` (salaried), `daily_allowance_amount` (salaried; additive to salary — ADR-040), `daily_wage_amount` (daily-rate), `effective_from*`, `effective_to`, `notes`
- **Permissions:** `driver_salary.read` / `driver_salary.manage` · **Entitlement:** `accounting.core`
- **Offline:** online-only.
- **States:** timeline of effective-dated rows; empty → "No structure recorded".
- **Validation:** effective ranges must not overlap (server); salaried needs monthly salary.
- **L10n:** `compensation.profile.*`
- **Visibility (decided, ADR-071):** driver access stays as currently enforced; nothing is widened.

### M22-DC-03 · Trip compensation (inclusive days) · UPDATED (V2.1 `company/compensation-approval`)
- **App / roles:** Mobile · O full, S enter · **Nav:** Trip detail › Compensation
- **Endpoints:** ⚠️ `GET|POST /trips/{trip}/compensation-entries`, ⚠️ `POST /driver-compensation/quote`, ⚠️ `POST /accounting/driver-compensation-entries/{id}/accrue`, ⚠️ `POST /accounting/driver-compensation-entries/{id}/payments`
- **Quote request:** `driver_id*`, `departure_date`, `return_date` (≥ departure), or `days` (1–65535), `entry_date`, `compensation_type`
- **Quote response:** `compensation_quote{days, rate, amount, max_selectable_days, compensation_type, rate_id, additive_to_monthly_salary, day_count_method: "inclusive_calendar_days"}`, `timezone`
- **Entry request:** `client_uuid`, `driver_id`, `days` or `departure_date`/`return_date`, `entry_date`, `compensation_type`, `notes`
- **Pay request:** `payment_account_id*`, `payment_date*`, `amount`, `client_uuid`
- **Permissions:** record — trip manager; accrue/pay — `driver_salary.manage` (O) · **Entitlements:** `trips.manage`, `accounting.core`
- **Offline:** online-only.
- **Changes vs V2.1:** show "Departure → Return (inclusive) = N days" explanation; separate **Accrue** and **Pay** buttons with status chips (Recorded → Accrued → Paid).
- **Validation:** return ≥ departure; no client day cap.
- **L10n:** `compensation.trip.*`, `.hint.inclusiveDays`, `.status.recorded|accrued|paid`
- **Blocked:** none.

### M22-DC-04 · Compensation history · NEW
- **App / roles:** Mobile · O full, S read · **Nav:** Driver detail › History
- **Endpoints:** ⚠️ `GET /accounting/drivers/{driver}/financial-ledger`, ⚠️ `GET /accounting/drivers/{driver}/salary-history`
- **Permissions:** `driver_salary.read` (+ `canReadDriverFinancials`) · **Entitlement:** `accounting.core`
- **Offline:** read cache.
- **States:** filter chips: Salary | Allowance | Wages | Advances | Reimbursements — kept as separate buckets, never netted into one "earnings" figure.
- **L10n:** `compensation.history.*`
- **Blocked:** per-driver list of compensation entries across trips (no endpoint; ledger used).

### M22-DC-05 · My daily compensation (driver) · UPDATED (V2.1 `driver/compensation`)
- **App / roles:** Mobile · D own assigned trip · **Nav:** Driver › Active trip › Compensation
- **Endpoints:** ⚠️ `POST /driver-compensation/quote`, ⚠️ `GET|POST /trips/{trip}/compensation-entries`
- **Shows:** eligible days (inclusive), applicable rate, calculated amount — per ADR-037. No company profit, freight totals or other drivers.
- **Offline:** **online-only** (compensation entry is not in the sync allowlist). Show disabled CTA with "Needs internet".
- **L10n:** `driver.compensation.*`
- **Blocked:** offline entry.
- **Deferred (ADR-071):** the design-only earnings figure. It has no approved calculation rule and is not a mandatory release requirement.

### M22-DC-06 · Monthly salary accrual and payment · UPDATED (V2.1 `company/salary-entry`)
- **App / roles:** Mobile · O · **Nav:** Accounting › Driver salary › Entry
- **Endpoints:** ✅ `POST /accounting/driver-salary-records`, ⚠️ `POST /accounting/driver-salary-records/{id}/payments`, ⚠️ `GET /accounting/drivers/{driver}/salary-history`
- **Accrue request:** `driver_id*`, `period_label*` (≤32), `period_start*`, `period_end*`, `gross_amount*`, `adjustment_amount`, `salary_history_id`, `client_uuid`, `notes`
- **Pay request:** `amount*`, `payment_date*`, `payment_account_id*`, `client_uuid`, `notes`
- **Changes vs V2.1:** prefill gross from active structure (DC-02); separate Accrue and Pay steps; daily allowance is shown as a separate line, not merged into salary.
- **Offline:** online-only.
- **L10n:** `salary.entry.*`
- **Blocked:** none.

### M22-DA-01 · Advance settlement · UPDATED (V2.1 `company/advance-settle`)
- **App / roles:** Mobile · O full, S preview · **Nav:** Trip detail › Advance settlement
- **Endpoints:** ⚠️ `GET /trips/{trip}/advance-settlement`, ✅ `GET /trips/{trip}/advances`, ⚠️ `POST /trips/{trip}/advance-returns`, ⚠️ `POST /accounting/trips/{trip}/advance-settlements/post`
- **Preview response:** `total_advance_amount, total_actual_expense_amount, utilized_amount, returned_amount, reimbursement_payable_amount, outstanding_amount, missing_settlement_evidence, accounting_note, events[]`
- **Return request:** `amount*`, `event_date*`, `payment_mode`, `notes`
- **Post request:** `settlement_date`, `payment_account_id`, `record_return`, `return_amount`
- **Permissions:** preview — `driver_advances.read`; post — `driver_settlements.manage` (O)
- **Offline:** online-only.
- **Rule:** advances are **not expenses** (ADR-031); never show them reducing profit.
- **L10n:** `advance.settle.*`, `.warning.missingEvidence`
- **Blocked:** historical settlement evidence (B-11).

### M22-DA-02 · Pay driver reimbursement · NEW
- **App / roles:** Mobile · O · **Nav:** Advance settlement › Reimbursement payable › Pay
- **Endpoints:** ⚠️ `POST /accounting/driver-advance-settlements/{driverAdvanceSettlement}/reimbursement-payments`, ✅ `GET /accounting/payment-accounts`
- **Request:** `amount*`, `payment_date*`, `payment_account_id*`, `client_uuid`, `notes`
- **Permissions:** `driver_settlements.manage` · **Offline:** online-only.
- **Validation:** amount ≤ `reimbursement_payable_amount` (server-enforced; show server error).
- **L10n:** `advance.reimburse.*`

### M22-DA-03 · My advance (driver) · UPDATED (V2.1 `driver/advance-summary`)
- **App / roles:** Mobile · D own · **Nav:** Driver › Active trip › Advance
- **Endpoints:** ✅ `GET /trips/{trip}/advances`
- **Offline:** read cache (advance *issue* by staff is queueable via `trip_advance.create`; driver only views).
- **Blocked:** settlement preview for drivers until driver access to `GET /trips/{trip}/advance-settlement` is verified; historical settlement evidence (B-11). Driver visibility itself is decided (ADR-071).
- **L10n:** `driver.advance.*`

## Mobile — Daily vehicle expenses

### M22-VE-01 · Expense entry — Vehicle daily mode · UPDATED (V2.1 `company/expense-entry`)
- **App / roles:** Mobile · O, S · **Nav:** Expenses › Add › Vehicle daily
- **Endpoints:** ✅ `POST /accounting/vehicle-fixed-expenses/enter`, ✅ `POST /vehicle-expenses` (existing operational record), ✅ `GET /expense-categories`, ✅ `POST /attachments`
- **Enter request:** `vehicle_id*`, `expense_code*`, `expense_date*`, `payment_date`, `amount*`, `payment_account_id`, `classification`, `expense_category_id`, `client_uuid`, `notes` (≤500), `entry_source`
- **Permissions:** `expenses.enter` or `expenses.manage` · **Entitlement:** `expenses.manage`
- **Offline:** **queueable** as `vehicle_expense.enter` (status `entered`, not posted).
- **States:** success says "Entered — awaiting approval", never "Posted".
- **L10n:** `expense.vehicleDaily.*`
- **Blocked:** annual insurance / road-tax recognition timing (B-21) — show as plain entry, no amortisation UI.

### M22-VE-02 · Vehicle expense approval and posting · NEW
- **App / roles:** Mobile · O · **Nav:** Expenses › Pending approval
- **Endpoints:** ✅ `POST /accounting/vehicle-fixed-expenses/{vehicleFixedExpense}/post`; ⛔ list of entered (unposted) items
- **Post request:** `amount*`, `transaction_date*`, `payment_account_id*`, `payment_date`, `client_uuid`, `notes`
- **Permissions:** `expenses.post` (separate from enter) · **Offline:** online-only.
- **Blocked:** **pending queue list** — no `GET` endpoint exists for vehicle fixed expenses. Until added, the screen can only post an item opened from its entry confirmation or from synced change feed. Do not build a fake list.
- **L10n:** `expense.approval.*`

## Mobile — FASTag

### M22-FT-01 · FASTag accounts · UPDATED (V2.1 `company/fastag`)
- **App / roles:** Mobile · O full, S read · **Nav:** Accounting › FASTag
- **Endpoints:** ✅ `GET /accounting/fastag-accounts`
- **Response:** `fastag_accounts[]`: `id, name, vehicle_id, provider_name, provider_code, custom_provider_name, fastag_provider_id, fastag_connection_id, wallet_scope (individual|shared), masked_tag_id, provider_account_ref, opening_balance, opening_balance_known, opening_balance_date, notes`
- **Changes vs V2.1:** group by bank/provider; chip **Individual** / **Shared wallet**; balance tile pulls FT-15 and shows **Calculated** and **Provider-verified** separately; "Manual" badge when no connection.
- **Entitlement:** `fastag` · **Offline:** read cache.
- **L10n:** `fastag.accounts.*`, `.badge.individual|shared|manual`, `.balance.calculated|verified|unknown`

### M22-FT-02 · Add FASTag account · NEW
- **Endpoints:** ✅ `POST /accounting/fastag-accounts`, ✅ `GET /accounting/fastag/providers`
- **Request:** `name*`, `wallet_scope` (individual|shared), `vehicle_id` (individual), `fastag_provider_id` or `provider_name`/`provider_code`/`custom_provider_name`, `fastag_connection_id` (optional), `masked_tag_id`, `provider_account_ref`, `opening_balance`, `opening_balance_known`, `opening_balance_date`, `notes`
- **Permissions:** `fastag.manage` (O) · **Offline:** online-only.
- **Validation:** if `opening_balance_known=false` hide/clear amount — unknown is not zero. Shared wallet → vehicle mapping via FT-04.
- **Rule:** works without any bank connection (manual mode is default).
- **L10n:** `fastag.accountForm.*`

### M22-FT-03 · FASTag account statement · NEW
- **Endpoints:** ⚠️ `GET /accounting/fastag-accounts/{id}/statement`, ⚠️ `GET /accounting/fastag-accounts/{id}/vehicle-mappings`
- **Roles:** O full, S read · **Offline:** read cache.
- **Shows:** transactions by type (recharge, toll, aggregate toll, refund, adjustment), funding source, mapped vehicles with effective dates.
- **L10n:** `fastag.accountDetail.*`

### M22-FT-04 · Map vehicles to FASTag wallet · NEW
- **Endpoints:** ✅ `POST /accounting/fastag/vehicle-mappings`
- **Request:** `fastag_account_id*`, `vehicle_id*`, `effective_from*`, `effective_to`, `external_tag_id` (≤128), `masked_tag_id` (≤64), `is_primary`, `notes`
- **Permissions:** `fastag.manage` · **Offline:** online-only.
- **Validation:** never display full tag numbers — masked only.
- **L10n:** `fastag.mapping.*`

### M22-FT-05 · Manual FASTag entry · UPDATED (V2.1 `company/fastag-entry`)
- **Nav:** FASTag account › Add entry · mode selector: **Individual toll | Trip total | Daily total | Recharge | Refund**
- **Endpoints:** ⚠️ `POST …/{id}/toll-transactions`, ✅ `POST …/{id}/aggregate-tolls`, ⚠️ `POST …/{id}/recharges`, ✅ `POST …/{id}/refunds`; ⛔ reversal
- **Individual toll:** `amount*`, `transaction_date*`, `accounting_date`, `trip_id`, `trip_expense_id`, `vehicle_id`, `plaza_id`, `plaza_name`, `client_uuid`, `external_transaction_id`, `payment_reference`, `evidence_path`, `notes`
- **Trip/Daily total:** `granularity*` (`trip_aggregate` | `daily_aggregate`), `funding_source` (wallet | payment_account | liability), `amount*`, `transaction_date*`, `trip_id`, `vehicle_id`, `payment_account_id`, plus optional fields as above
- **Recharge:** `amount*`, `transaction_date*`, `payment_account_id*`, `vehicle_id`, `client_uuid`, `external_transaction_id`, `payment_reference`, `evidence_path`, `notes`
- **Refund:** `amount*`, `transaction_date*`, `refund_of` (toll | recharge), `payment_account_id`, `trip_id`, `vehicle_id`, `client_uuid`, `external_transaction_id`, `notes`
- **Permissions:** `fastag.manage` · **Offline:** online-only (not in sync allowlist).
- **Rule:** a trip toll already entered as a trip expense must link `trip_expense_id` — UI warns about double expense.
- **Blocked:** **Reversal** — no FASTag transaction reversal endpoint. Show disabled action with "Not available yet".
- **L10n:** `fastag.entry.mode.*`, `.warning.duplicateExpense`

### M22-FT-06 · Online toll payment · NEW
- **Endpoints:** ✅ `POST /accounting/online-toll-payments`
- **Request:** `vehicle_id*`, `payment_mode*` (direct_online | liability_settlement), `payment_date*`, `amount*`, `payment_account_id*`, `trip_id`, `trip_expense_id`, `fastag_account_id`, `external_reference`, `client_uuid`, `notes`
- **Permissions:** `online_toll.manage` (O) · **Offline:** online-only.
- **Blocked:** exact banking/UPI mechanism pending (B-20) — label as "Recorded payment", not a payment initiation.
- **L10n:** `fastag.onlineToll.*`

### M22-FT-07 · Optional bank connections · NEW
- **Endpoints:** ✅ `GET /accounting/fastag/providers`, ✅ `GET|POST /accounting/fastag/connections`
- **Provider response:** `providers[]{id, code, name, status, supports_live_api, capabilities, connectable_now}`
- **Connection request:** `fastag_provider_id*`, `display_name*` (≤160), `credentials` (object; sent once, never displayed back)
- **Connection response:** `id, uuid, fastag_provider_id, display_name, status, credential_fingerprint, verified_at, revoked_at, capabilities_snapshot`
- **Permissions:** read `fastag.read`; connect `fastag.manage` · **Entitlement:** `fastag.multi_provider`
- **Mandatory UI rules:**
  - Providers with `connectable_now=false` render as **"Planned — not available"**; no connect button.
  - The `test` provider renders only with a **"Synthetic test provider — not a bank"** badge and only in non-production builds; never listed under "Banks".
  - Header copy: "Bank connection is optional. Manual FASTag entry works without it."
- **Offline:** online-only.
- **Blocked:** live bank connections and automatic sync (`fastag.auto_sync`, `fastag.live_sync` planned; B-FASTAG-01/02).
- **L10n:** `fastag.connections.*`, `.badge.planned|synthetic|verified|revoked`

### M22-FT-08 · Connection detail and sync history · NEW
- **Endpoints:** ✅ `POST …/connections/{id}/verify`, ⚠️ `GET …/{id}/capabilities`, ⚠️ `GET …/{id}/discover-accounts`, ✅ `POST …/{id}/retrieve-transactions` (`cursor`, `from`, `to`), ✅ `POST …/{id}/sync` (`idempotency_key`, `max_pages` 1–20, `page_size` 1–50), ✅ `GET /accounting/fastag/sync-runs`, ⚠️ `POST …/{id}/disconnect`
- **Sync run response:** `id, uuid, status, run_type, fetched_count, staged_count, duplicate_count, journal_created_count (always 0), next_cursor, started_at, finished_at, summary`
- **Permissions:** view `fastag.read`; actions `fastag.manage` · **Entitlements:** `fastag.multi_provider`; Sync button requires `fastag.sync.synthetic` and is labelled **"Run test sync"**.
- **Copy rule:** "Synced rows are staged for review. No accounting entries are created by sync."
- **Offline:** online-only.
- **Blocked:** scheduled/automatic live sync.
- **L10n:** `fastag.connectionDetail.*`

### M22-FT-09 · Upload FASTag statement · NEW
- **Endpoints:** ✅ `GET|POST /accounting/fastag/statement-imports`
- **Request (multipart):** `file*` (XLSX/CSV), `fastag_account_id`, `fastag_connection_id`, `mapping_profile_id`, `idempotency_key`
- **Response:** `statement_import{id, uuid, status, file_format, original_filename, row_count, staged_count, issue_count, duplicate_content, overlapping_range, financial_posting_blocked, statement_from, statement_to}`
- **Permissions:** `fastag.import` (O, S) · **Entitlement:** `fastag.statement_import` · **Offline:** online-only.
- **States:** duplicate file → show `duplicate_content` notice; overlapping range → warning chip.
- **L10n:** `fastag.statementUpload.*`

### M22-FT-10 · Map statement columns and preview · NEW
- **Endpoints:** ✅ `GET /accounting/fastag/statement-mapping-profiles`, ✅ `POST …/statement-imports/{id}/preview` (`mapping_profile_id`, `column_map`)
- **Profile response:** `mapping_profiles[]{id, code, name, version, provider_hint, is_system, amount_mode, locale_labels}`
- **Preview response:** `preview` rows, `issues[]`, `summary`
- **Blocked:** saving a custom mapping profile (no create endpoint); real bank formats pending B-FASTAG-03.
- **L10n:** `fastag.statementMapping.*`

### M22-FT-11 · Validate statement · NEW
- **Endpoints:** ✅ `GET …/statement-imports/{id}`, ✅ `POST …/statement-imports/{id}/validate`
- **States:** row-level issue list grouped by severity; success copy "Rows staged for reconciliation. No journals created."
- **L10n:** `fastag.statementValidate.*`

### M22-FT-12 · FASTag reconciliation · NEW
- **Endpoints:** ✅ `GET /accounting/fastag/reconciliation` (`reconciliation_status`, `fastag_account_id`), ⚠️ `POST …/reconciliation/suggest-individual/{staged}`, ✅ `GET …/reconciliation-contract`
- **Response:** `staged_transactions[]` with `reconciliation_status`, link rows `link_type, match_status, match_method, manual_amount, staged_total, difference_amount, expense_already_recognized, approval_status`
- **Tabs:** Individual | Aggregate | Differences.
- **Permissions:** view `fastag.read`; suggest `fastag.reconcile` · **Entitlements:** `fastag.statement_import`, `fastag.trip_matching`
- **Blocked:** GPS-assisted matching (`fastag.gps_reconciliation` planned).
- **L10n:** `fastag.reconciliation.*`

### M22-FT-13 · Allocate statement rows to aggregate entry · NEW
- **Endpoints:** ✅ `POST /accounting/fastag/reconciliation/allocate-aggregate`
- **Request:** `manual_fastag_transaction_id*`, `staged_transaction_ids*` (≥1)
- **Shows:** running `staged_total` vs `manual_amount` and `difference_amount` (server values).
- **Permissions:** `fastag.reconcile` (O) · **L10n:** `fastag.aggregateAllocate.*`

### M22-FT-14 · Difference review and approval · NEW
- **Endpoints:** ✅ `POST …/reconciliation/{id}/review` (`decision*` confirm | reject | needs_review, `notes` ≤1000), ✅ `POST …/reconciliation/{id}/approve` (`create_journal`)
- **Rules:** Review and Approve are separate buttons. `create_journal` toggle defaults **off** and is disabled when `expense_already_recognized=true` (prevents double expense). Show `journal_created_on_approve` result.
- **Permissions:** `fastag.reconcile` (O only) · **Offline:** online-only.
- **Blocked:** final P&L classification of FASTag differences (B-02).
- **L10n:** `fastag.differenceReview.*`

### M22-FT-15 · Wallet balance reconciliation · NEW
- **Endpoints:** ✅ `GET /accounting/fastag-accounts/{id}/balance-reconciliation`
- **Response:** `balance_reconciliation{fastag_account_id, wallet_scope, opening_balance_known, opening_balance, recharges, wallet_toll_deductions, refunds, adjustments, calculated_closing_balance, provider_verified_balance, difference, unmatched_staged_count…}`
- **Rules:** **Calculated** and **Provider-verified** shown as two separate figures with source labels. `null` → "Unknown" (e.g. opening balance unknown ⇒ calculated is unknown). Difference shown only when both known.
- **Blocked:** low-balance alerts (`fastag.balance_alerts` planned).
- **L10n:** `fastag.walletBalance.*`

## Mobile — Trip fuel mileage

### M22-FM-01 · Complete round trip (driver) · UPDATED (V2.1 `driver/trip-completion`)
- **App / roles:** Mobile · D own assigned trip · **Nav:** Driver › Active trip › Complete
- **Endpoints:** ⚠️ `POST /driver/trips/{trip}/complete` (driver alias) / ✅ `POST /trips/{trip}/complete`, ✅ `POST /attachments`, ✅ `POST /sync/attachments`, ✅ `GET /driver/diesel-entries`
- **Request:** `odometer_end`, `reason`, optional fuel evidence: `opening_tank_litres`, `closing_tank_litres`, `requested_method` (tank_balance | full_tank_to_full_tank | purchased_fuel_estimate), `opening_full_tank_diesel_entry_id`, `closing_full_tank_diesel_entry_id`, `opening_photo_attachment_id`, `closing_photo_attachment_id`
- **Permissions:** `trips.status.update.own`; fuel evidence on own assigned trip · **Entitlements:** `trips.manage`; fuel evidence `mileage.trip`
- **Offline:** **queueable** as `trip.complete` with the same payload; meter photos via attachment queue. Any locally computed KM/L is labelled **"Provisional — server will confirm"**.
- **UI rules:** fuel section is **optional and collapsed**; method picker has **no preselected default** (B-MILE-01); empty tank field ≠ 0 (send `null`). Completion is never blocked by missing fuel evidence.
- **Validation:** `odometer_end` ≥ trip `odometer_start` (server rejects otherwise; show chronology error); litres ≥ 0.
- **L10n:** `driver.tripCompletion.*`, `mileage.method.*`, `.hint.optionalFuel`
- **Blocked:** none.

### M22-FM-02 · Trip completion and verification · UPDATED (V2.1 `company/trip-verify`)
- **App / roles:** Mobile · O, S · **Nav:** Trip detail › Complete / Verify
- **Endpoints:** ✅ `POST /trips/{trip}/complete` (same fields as FM-01), ✅ `POST /trips/{trip}/verify` (`reason`), ✅ `GET /trips/{trip}/fuel-mileage`, ⚠️ `GET /trips/{trip}/round-trip-report`
- **Changes vs V2.1:** mileage card (from FM-05) shown before Verify; status chip Complete/Incomplete/Unavailable/Estimated/Invalid.
- **Offline:** complete queueable; verify online-only.
- **L10n:** `trip.verify.*`

### M22-FM-03 · Tank readings and fuel evidence · NEW
- **App / roles:** O, S full; D own assigned trip · **Nav:** Trip detail › Fuel evidence
- **Endpoints:** ✅ `POST /trips/{trip}/fuel-readings`, ✅ `GET /diesel-entries`, ✅ `POST /attachments`
- **Request:** `opening_tank_litres`, `closing_tank_litres` (≥0 or null), `requested_method`, `opening_full_tank_diesel_entry_id`, `closing_full_tank_diesel_entry_id`, `opening_photo_attachment_id`, `closing_photo_attachment_id`, `client_uuid`
- **Offline:** online-only as a standalone edit (not in allowlist); offline capture must go through FM-01 `trip.complete` payload.
- **UI:** full-tank boundary pickers list the vehicle's diesel entries flagged full tank; explain that the opening refill is excluded.
- **L10n:** `mileage.fuelEvidence.*`

### M22-FM-04 · Fuel transfer or drain · NEW
- **Endpoints:** ✅ `POST /fuel-tank-movements`
- **Request:** `vehicle_id*`, `trip_id`, `movement_type*` (transfer_in | transfer_out | drain | other), `litres*` (>0), `occurred_at`, `notes`, `client_uuid`
- **Permissions:** `diesel.manage` (O, S) · **Offline:** online-only; `client_uuid` prevents duplicates on retry.
- **Blocked:** movement history list (no GET).
- **L10n:** `mileage.tankMovement.*`

### M22-FM-05 · Trip mileage result · NEW (shared O/S/D-own)
- **Endpoints:** ✅ `GET /trips/{trip}/fuel-mileage/preview` (`method`), ✅ `GET /trips/{trip}/fuel-mileage`, ✅ `POST /trips/{trip}/fuel-mileage/calculate` (`method`, `force_new_version`), ✅ `GET /gps/trips/{trip}/route`
- **Snapshot response:** `id, trip_id, vehicle_id, calculation_version, measurement_method, calculation_status, is_estimated, distance_km, odometer_start_km, odometer_end_km, gps_observed_distance_km, fuel_purchased_litres, fuel_purchased_amount, fuel_consumed_litres, fuel_consumed_known, km_per_litre, purchased_cost_per_km, low_mileage_warning, creates_expense_journal (false), data_completeness, source_refs, result, calculated_at`
- **Permissions:** view `trips.read` / driver `trips.read.own`; calculate `trips.manage` · **Entitlements:** `mileage.trip`; GPS distance only with `gps.tracking`
- **UI rules:**
  - Headline label depends on `is_estimated`: **"Actual KM/L"** vs **"Estimated KM/L (purchased fuel)"** — different icon and chip; never side-by-side without labels.
  - **Odometer distance** (authoritative) and **GPS distance** (observational) in separate rows; GPS never replaces odometer.
  - `fuel_consumed_known=false` → "Fuel consumed: Unknown".
  - "Purchased fuel cost per KM" label always includes the word *purchased*. No consumed-fuel cost.
  - Driver variant hides `fuel_purchased_amount`, `purchased_cost_per_km` and any financial value.
- **Offline:** read cache of last snapshot.
- **L10n:** `mileage.tripResult.*`, `mileage.status.*`, `mileage.method.*`
- **Blocked:** consumed-fuel cost per KM (no valuation policy).

### M22-FM-06 · Vehicle mileage report · UPDATED (V2.1 `company/mileage-report`)
- **Endpoints:** ✅ `GET /vehicles/{vehicle}/mileage-report` (`from`, `to`, `include_estimated`), ✅ `GET /vehicles/{vehicle}/fuel-mileage` (`to_entry_id`)
- **Response:** `vehicle_mileage_report{vehicle_id, actual{total_distance_km, total_fuel_consumed_litres, weighted_km_per_litre, purchased_cost_per_km_label, purchased_cost_per_km, snapshot_count}, estimated{total_distance_km, total_fuel_purchased_litres, weighted_estimated_km_per_litre, is_estimated, snapshot_count}, actual_and_estimated_combined:false, note, cross_month_allocation_policy:"pending", period_label, period_label_note, trip_count_actual, trip_count_estimated, warnings[]}`
- **Changes vs V2.1:** two separate summary cards (Actual / Estimated); trip-wise list; expected vs observed line from settings; odometer vs GPS distance column; footnote "Weighted = total distance ÷ total fuel".
- **Permissions:** `reports.read` · **Entitlements:** `mileage.trip`, `reports`
- **Blocked:** fleet-wide report across all vehicles (no endpoint).
- **L10n:** `mileage.vehicleReport.*`

### M22-FM-07 · Monthly and yearly mileage trend · NEW
- **Endpoints:** ✅ `GET …/mileage-report/monthly` (`period_code*`, e.g. `2026-11`), ✅ `GET …/mileage-report/yearly` (`year*`)
- **UI rules:** persistent banner from `period_label_note`: "Completed-trip period summary — not calendar fuel consumption". Trend chart: actual solid, estimated dashed, never merged.
- **Blocked:** true calendar-period consumption (B-MILE-02).
- **L10n:** `mileage.periodReport.*`

### M22-FM-08 · Driver-wise mileage · NEW
- **Endpoints:** ✅ `GET /drivers/{driver}/mileage-report`
- **Response:** `driver_id, actual{…weighted}, note ("estimated rows excluded"), trip_count`
- **Roles:** O full, S read; **not** visible to drivers (no peer comparison).
- **L10n:** `mileage.driverReport.*`

### M22-FM-09 · Vehicle mileage settings · NEW
- **Endpoints:** ✅ `GET|PUT /vehicles/{vehicle}/mileage-settings`
- **Request:** `preferred_method`, `expected_km_per_litre` (>0), `low_mileage_threshold_km_per_litre` (>0), `tank_capacity_litres` (>0), `warnings_enabled`, `effective_from`, `effective_to`
- **UI rules:** preferred method empty by default with hint "Client preference pending — choose per vehicle"; expected KM/L has no prefilled number.
- **Offline:** online-only.
- **L10n:** `mileage.settings.*`

### M22-FM-10 · Low-mileage warnings · NEW
- **Endpoints:** ✅ `GET /vehicles/{vehicle}/mileage-warnings`
- **Response:** `mileage_warnings[]{id, trip_id, observed_km_per_litre, threshold_km_per_litre, from_verified_measurement}`
- **Rule:** list only shows server warnings (generated from verified, non-estimated results). No client-side warning generation.
- **Blocked:** acknowledge/dismiss; push notifications.
- **L10n:** `mileage.warnings.*`

### M22-FM-11 · Diesel history · UPDATED (V2.1 `company/fuel-history`)
- **Endpoints:** ✅ `GET /diesel-entries`, ✅ `GET /vehicles/{vehicle}/fuel-mileage`, ✅ `GET /vehicles/{vehicle}/odometer-logs`
- **Changes vs V2.1:** full-tank marker; link from entry to trip mileage result; purchased litres/amount labelled "Purchased".
- **L10n:** `fuel.history.*`

## Mobile — Shared

### M22-SH-01 · Offline sync · UPDATED (V2.1 `shared/offline-sync`)
- **Endpoints:** ✅ `POST /sync/push`, ✅ `GET /sync/operations/{uuid}`, ✅ `GET /sync/conflicts`, ✅ `POST /sync/conflicts/{id}/resolve`
- **Changes:** new operation labels (`vehicle_expense.enter`, `trip.complete` with fuel evidence); per-item status Pending / Sent / Failed (reason) / Conflict; "Keep on device" on logout or company switch with pending items.
- **L10n:** `sync.queue.op.*`, `.status.*`

### M22-SH-02 · Feature locked / planned · UPDATED (V2.1 `company/feature-locked`)
- **Endpoints:** ✅ `GET /subscription/entitlements`, ✅ `GET /subscription/current`
- **Variants:** "Not in your plan" (entitled=false, feature available) vs **"Coming later"** (catalog availability `planned`). Planned features never show an upgrade CTA.
- **Blocked:** live checkout (B-SaaS-02).
- **L10n:** `saas.featureLocked.variant.notInPlan|planned`

---

## Super Admin

All Super Admin screens: platform session (Sanctum cookie + CSRF), `platform` + `platform.mfa` middleware, online-only, no tenant context, no tenant ledgers, credentials or unrestricted GPS.

### SA22-01 · FASTag provider catalog · NEW — **BLOCKED**
- **Nav:** Integrations › FASTag providers
- **Endpoints:** ⛔ platform provider list. The tenant route `/accounting/fastag/providers` requires tenant context and **must not** be called from Super Admin.
- **Intended content:** provider code/name, status, `supports_live_api`, capability list, connectability classification (Planned / Synthetic test / Live).
- **L10n:** `admin.fastagProviders.*` · **Theme:** V2.1 table pattern (`plans` screen).

### SA22-02 · Provider capability and integration status · NEW — **BLOCKED**
- **Endpoints:** ⛔ platform provider detail. No tenant connection counts, credentials or transactions may ever be shown.
- **L10n:** `admin.fastagProviderDetail.*`

### SA22-03 · Plan feature configuration · UPDATED (V2.1 `feature-matrix`)
- **Endpoints:** ✅ `GET|POST /platform/saas/plans`, ⚠️ `PATCH /platform/saas/plans/{plan}`, ⚠️ `POST /platform/saas/plans/{plan}/versions`, ⚠️ `GET /platform/saas/features`
- **Version request:** `currency`, `price_monthly`, `price_yearly`, `trial_enabled`, `trial_days`, `limit_vehicles`, `limit_drivers`, `limit_users`, `limit_storage_bytes`, `feature_codes[]`
- **UI rules:** features with availability `planned` are shown greyed with "Planned" and cannot be checked; `fastag.sync.synthetic` shows "Test only — not for customer plans". Server-side rejection of planned codes is **not verified** — flagged as a contract gap.
- **L10n:** `admin.featureMatrix.*`

### SA22-04 · Feature availability · NEW
- **Endpoints:** ⚠️ `GET /platform/saas/features`, ⚠️ `POST /platform/saas/features`
- **List response:** `features[]{code, name, description, module_group, availability (planned|implemented|available), is_active, operational}`
- **Upsert request:** `code*`, `name*`, `description`, `module_group`, `availability*`, `is_active`, `sort_order`
- **Derived display class** (client-side, from code + availability): **Live** (available, non-synthetic), **Synthetic/test** (`fastag.sync.synthetic`), **Implemented (not sold)**, **Planned**.
- **Blocked:** promoting `fastag.auto_sync`, `fastag.live_sync`, `eta.provider` to available (B-FASTAG-01, B-GPS-03) — confirm dialog must refuse in UI; backend guard is a gap.
- **L10n:** `admin.featureAvailability.*`

### SA22-05 · Platform integration health · NEW — **PARTIAL**
- **Endpoints:** ✅ `GET /health`; ⛔ per-integration status
- **Available now:** API/database/timestamp from `/health`. Everything else shown as "Not monitored yet" (not green).
- **L10n:** `admin.integrationHealth.*`

### SA22-06 · Support access grants · UPDATED (V2.1 `support-access`) — **BLOCKED**
- **Endpoints:** ⛔ support-access grant API. Do not mock grants in production builds.

### SA22-07 · Request support access · UPDATED (V2.1 `support-access-request`) — **BLOCKED**
- **Endpoints:** ⛔. Required future fields (spec only): tenant, scope, reason, duration, tenant-owner approval.

### SA22-08 · Support access audit · NEW — **PARTIAL**
- **Endpoints:** ✅ `GET /platform/audit-events` (`company_id`, `action`, `per_page` ≤100)
- **Rule:** redacted payloads only; no financial values.
- **Blocked:** grant-specific event types until SA22-06 API exists.

### SA22-09 · GPS retention configuration · NEW — **BLOCKED**
- **Endpoints:** ⛔. Retention is server environment config (`GPS_RETENTION_DAYS` unset, purge disabled); duration pending B-GPS-01. Tenant route `POST /gps/retention/purge` is not a platform API.

### SA22-10 · Billing and payment provider settings · UPDATED (V2.1 `billing-settings`) — **BLOCKED**
- **Endpoints:** ⛔ payment-provider config API. `POST /saas/payment-webhooks/test` is a test webhook receiver, not configuration.
- **Rule:** show "Live payment gateway disabled" state; never collect gateway credentials in UI (B-SaaS-02).

---

## Coverage summary

| Metric | Count |
|--------|------:|
| V2.2 screen entries | 53 (mobile 43, Super Admin 10) |
| Endpoint references | 121 |
| Distinct implemented endpoints used | 97 |
| References to implemented routes missing from OpenAPI | **0** (35 V2.2 references documented in 0.19.0) |
| References to **missing** backend routes (⛔) | 9 |
| Screens with at least one implemented endpoint | 47 |
| Screens fully blocked (no usable endpoint) | 6 (SA22-01, 02, 06, 07, 09, 10) |

## Contract gaps

### A. Implemented routes — documented in OpenAPI 0.19.0

The V2.2 handoff listed these as implemented but absent from OpenAPI 0.18.0. Phase 7-PRE added an operation for each. `operationId` values are on the paths in `docs/openapi.yaml` and on each screen in `docs/UI_V2_2_SCREEN_INVENTORY.json`.

Historical list (all now documented):

`GET /accounting/cash-credit-facilities/{id}` · `POST /driver-compensation/rates` · `POST /driver-compensation/quote` · `GET|POST /trips/{trip}/compensation-entries` · `POST /accounting/driver-compensation-entries/{id}/accrue` · `POST /accounting/driver-compensation-entries/{id}/payments` · `GET|POST /accounting/drivers/{driver}/salary-history` · `GET /accounting/drivers/{driver}/financial-ledger` · `POST /accounting/driver-salary-records/{id}/payments` · `GET /trips/{trip}/advance-settlement` · `POST /trips/{trip}/advance-returns` · `POST /accounting/trips/{trip}/advance-settlements/post` · `POST /accounting/driver-advance-settlements/{id}/reimbursement-payments` · `GET /accounting/fastag-accounts/{id}/statement` · `GET /accounting/fastag-accounts/{id}/vehicle-mappings` · `POST /accounting/fastag-accounts/{id}/toll-transactions` · `POST /accounting/fastag-accounts/{id}/recharges` · `GET /accounting/fastag/connections/{id}/capabilities` · `GET /accounting/fastag/connections/{id}/discover-accounts` · `POST /accounting/fastag/connections/{id}/disconnect` · `POST /accounting/fastag/reconciliation/suggest-individual/{staged}` · `POST /driver/trips/{trip}/complete` · `GET /trips/{trip}/round-trip-report` · `GET|POST /platform/saas/features` · `PATCH /platform/saas/plans/{plan}` · `POST /platform/saas/plans/{plan}/versions`

Phase 7-PRE documented all **136** previously missing operations. OpenAPI 0.19.0 now has **388** operations, matching the supported `/api/v1` route set. The OpenAPI completeness prerequisite in `docs/PHASE_7_IMPLEMENTATION_PLAN.md` is done. Section B (no backend route) is unchanged.

### B. Missing backend capability (⛔) — blocked UI actions

| Needed for | Missing capability |
|------------|--------------------|
| M22-VE-02 | List of entered (unposted) vehicle fixed expenses |
| M22-FT-05 | FASTag transaction reversal |
| SA22-01/02 | Platform-scoped FASTag provider catalog/detail |
| SA22-05 | Platform integration health per integration |
| SA22-06/07 | Support access grant request/approve/revoke |
| SA22-09 | Platform GPS retention policy read API (value itself pending B-GPS-01) |
| SA22-10 | Payment provider configuration status (live gateway disabled, B-SaaS-02) |

Additional non-blocking gaps: no GET for compensation rates, tank movements, or custom statement mapping profile create; no fleet-wide mileage report; no warning acknowledge; server-side guard against assigning `planned` features to plans not verified.
