# API Changelog

## 0.23.40 — 9 December 2026 (UAT-015: owner access from the partner record)

- New: `POST /partners/{partner}/owner-access` (owner only). `POST` and `PATCH /partners` accept `enable_owner_login` and `current_pin`.
- Owners get `owner_access` on partner reads; `GET /memberships/team` members carry `partner_id`.
- While a partner has owner access: `mobile` and `email` read from the login and cannot be changed through the partner (422 `partner_identity_is_login`); archiving is refused (422 `partner_has_access`). Unlinked partners behave as before.
- Additive migration `2026_12_09_110000_link_partners_to_memberships`.

## 0.23.39 — 9 December 2026 (UAT-021: PIN recovery by an operator; Forgot PIN by email)

- New (super admin, with re-authentication): `GET /platform/companies/{company}/members`, `GET …/members/{membership}`, `POST …/temporary-pin`, `POST …/login`, `POST …/sessions/revoke`. New server command `php artisan pin:temporary {user} [--company=] [--reason=] [--generate]`.
- `POST /auth/mobile/pin-login` accepts a temporary PIN (once). The response has `pin_temporary: true`; that session may only read `/me` and memberships, select the company, set a PIN and sign out; everything else is 403 `pin_change_required`. No emailed device code is asked for it.
- `POST /me/pin/migrate` accepts `temporary_pin` (app 0.3.0 keeps sending `password`).
- `POST /auth/mobile/pin/forgot` accepts `email`; `mobile` is still accepted from app 0.3.0.
- `GET /me` answers 401 `pin_required` (and ends the token) for a password session with nothing left to open, instead of an empty company list that the app showed as “Permission not available”.
- With `AUTH_LEGACY_PASSWORD=false`, mobile password sign-in is refused for every non-platform account and company registration requires a PIN. Super Admin sign-in is not affected.
- `GET /activity` details may include `member` (the person a sign-in change was made to) and `sessions_revoked`.
- Additive migration `2026_12_09_100000_add_temporary_pins`.

## 0.23.38 — 8 December 2026 (existing accounts move to a PIN without email)

- New: `POST /me/pin/migrate`. A password session sets a 6-digit PIN after proving the password again, for every mobile role. No email is sent and no contact detail is marked verified. The registered number is kept; a number is accepted only when the account has none. The same token continues as a PIN session of the chosen company; the password is refused for the migrated companies.
- `pin_setup_required` (login and `GET /me`) is now true for any password session, of any role, with no 6-digit PIN yet. Before: owners only.
- An owner's phone confirmed at migration is not asked for an emailed code, even while the email is unverified.
- No migration beyond those of 0.23.35–0.23.36.

## 0.23.37 — 8 December 2026 (UAT-020: trip save refusals)

- Trips, trip loads, freight quote and offline trip/load sync read amounts and quantities typed with Indian or western grouping commas, a ₹ sign, spaces, a trailing dot, or Gujarati or Hindi digits. Unclear forms such as `12,5` are still refused.
- Trip and load refusals now carry `error.details.<field>`. New codes: `driver_not_linked`, `vehicle_inactive`, `driver_inactive`, `choice_missing`, `freight_inputs_missing`; `assignment_conflict` when the vehicle or driver is linked to someone else (all 422; before: `validation_error` without a field). A chosen record from another company or deleted is refused as `choice_missing` instead of being stored or answering 404. Offline trip creation refused for these is `rejected` with the code, not `conflict`.
- No new required field. Requests from the installed app are accepted as before. No migration.

## 0.23.36 — 8 December 2026

- Diesel create and update accept `bill_amount` (stored exactly); entries return `entry_basis`. Additive migration `2026_12_08_140000`.
- New: `GET /activity?subject=&subject_id=&page=` (owners, `company.activity.read`). `diesel.updated` events now keep old and new values; offline-applied entries are logged.

## 0.23.35 — 8 December 2026 (UAT-017: mobile number + 6-digit PIN for everyone)

- `POST /auth/mobile/pin-login` now serves owners too, takes 6 digits (4 only for PINs not yet replaced) and `email_code`; it may answer `verify_device`.
- New: `POST /auth/mobile/pin/forgot`, `POST /me/pin/email-code`, `POST /me/pin`, `POST /me/recovery-email`, `POST /me/recovery-email/confirm`; web page `/account/pin`.
- `POST /auth/register-company` accepts `pin` + `pin_confirmation` instead of `password`.
- Staff and driver PINs must be 6 digits. `DELETE .../pin` turns app login off for that company (PIN and old password refused). Driver and team rows add `login_state`.
- Owner changes (`POST /memberships/invite` role owner, `PATCH|DELETE /memberships/{id}`) need `current_pin` when the caller has a PIN. An owner invite with email and mobile needs no password and sends a set-up link.
- `POST /auth/mobile/login` answers 422 `pin_required` once all of a person's memberships use a PIN. Sign-in and `GET /me` add `has_pin`, `pin_setup_required`.
- Migration `2026_12_08_130000` (additive), applied to `transportpro`. Email must be configured: see `docs/AUTH_MIGRATION.md`.

## 0.23.34 — 8 December 2026 (client UAT: diesel, corrections, PIN sign-in)

- New: `POST /auth/mobile/pin-login` (mobile + 4-digit PIN, office staff and drivers), `POST|DELETE /memberships/{membership}/pin`, `POST|DELETE /drivers/{driver}/pin`. `POST /memberships` accepts `pin`; `password` is not needed with it. Sign-in and `GET /me` add `pin_session`.
- Diesel: `GET .../applicable-rate` accepts `date`; create and update accept `save_rate_to_pump` (needs `masters.manage`). A back-dated entry takes that day's rate. An edit keeps the stored rate unless the pump or rate changes.
- Diesel: a posted entry is corrected by `PATCH /diesel-entries/{id}` with `correction_reason`, for callers with `accounting.reverse` or `accounting.manage`. The original journal is reversed, one `diesel_entry_correction` journal is posted and the pump payable is updated; `diesel_entry_corrections` keeps before and after. Others get 422 `diesel_posted`. Also 422 `correction_reason_required`, `diesel_posted_mode` (cash↔credit), `diesel_correction_paid` (below the paid amount, or pump change on a paid bill), `period_locked`. `POST /journal-entries/{id}/reverse` refuses diesel journals with 422 `use_diesel_correction`. A driver cannot edit a verified entry (422 `diesel_verified`). New codes `rate_missing`, `rate_reason_required`, `odometer_too_low`, `odometer_too_high`.
- Diesel lists are ordered by entry date. Diesel and trip expense rows add `trip_number`; diesel rows add `posted` and expense rows `locked`. The diesel report adds a trip column.
- `PATCH /trips/{trip}` accepts `odometer_start` and `odometer_end` corrections before verification.
- Fixed: invalid `compensation_type` on salary history now answers 422, not 500; the first load of a new trip keeps its place ids and names.
- Final UAT round: `POST /drivers` and `PATCH /drivers/{id}` accept `pin` and `pin_confirmation` to switch on app login in the same request (one login per mobile number, reused when it exists). A changed mobile number moves the login and ends its sessions; 422 `login_mobile_shared` or `mobile_in_use` when it cannot. Driver resources add `login_mobile`. `POST /drivers/{id}/pin`, `POST /memberships/{id}/pin` and `POST /memberships` accept an optional `pin_confirmation`. Sending a PIN needs driver-access management.
- Final UAT round: a diesel rate that differs from the pump rate no longer needs `rate_override_reason` (still accepted and kept); `rate_reason_required` is no longer returned on create. Offline diesel may carry `rate_per_litre`. Offline refusals now carry the specific code (`odometer_too_low`, `rate_missing`, …) instead of `sync_validation_failed`.
- `GET /fuel-pumps/{id}/applicable-rate?date=` adds `last_paid` (`rate_per_litre`, `filled_on`): the rate on the latest bill at that pump on or before the date, when the pump has no rate for it. Verified bills and bills not entered by a driver only. A suggestion; pump rate history is unchanged. A pump may be created without `current_diesel_rate` (it already could); the mobile form no longer asks for it.
- PIN: wrong tries from a phone that signed in before no longer lock that phone; other phones share the number's lock. PINs carry a key id (`PIN_KEYS`, `PIN_KEY_ID`); PINs set before survive an `APP_KEY` change through `APP_PREVIOUS_KEYS` and move to the current PIN key at the next sign-in. `php artisan pin:keys` lists PINs per key.
- Migrations `2026_12_08_100000`, `110000` (diesel corrections) and `120000` (PIN key id, known devices), all additive. Applied to `transportpro`. Run them before serving this code.

## 0.23.33 — 7 December 2026 (subscription features enforced by the API)

- Behaviour change: company routes now answer 403 `subscription_feature_denied` (`details.feature_code`, `details.feature_codes`) when the plan holds none of the features that open them. Applies to paid, trial, complimentary and lifetime access. Reading existing records and finishing them stays open; report endpoints need `reports` (ledger lists also open with their ledger), export create and download need `exports`.
- `POST /sync/push`: a refused operation is `failed` with `subscription_feature_denied` and nothing is written. The same `operation_uuid` applies after the feature is switched back on.
- Party receipts and pump payments stay open while that party or pump has an outstanding amount.
- Creating a driver login and accepting an invitation now count against the users limit.
- GPS consent withdrawal and session stop no longer need `gps.tracking`.
- `GET /sync/bootstrap` trips include `trip_number`.
- No migration. Before serving this code, check that each company's subscription holds the features it uses.

## 0.23.32 — 7 December 2026 (complimentary and lifetime free access)

- New under `/platform/saas/companies/{company}/complimentary`: `GET` history and options, `POST` grant, `PATCH` features and limits, `POST /extend`, `POST /revoke`, `POST /convert-to-paid`. Writes are super admin only.
- `GET /platform/companies` and `GET /platform/saas/subscriptions` accept `access=paid|trial|complimentary|lifetime|expired|suspended`.
- `access_type` added to the platform company subscription, company summaries, subscription directory rows, entitlement snapshots and `GET /subscription/current`; `is_complimentary` where the row is a subscription.
- Dashboard/directory counts: `active` now means paid; `complimentary` and `lifetime` are counted apart. Upcoming expiry rows may be `complimentary_expiry`.
- Invoicing, renewal and plan-change requests answer 422 `subscription_complimentary` for free access.
- A late payment event for a replaced subscription is recorded but no longer reactivates it.
- Migration `2026_12_07_000000` adds `saas_subscriptions.is_complimentary` and `complimentary_reason`. Run it before serving this code.

## Unreleased — 6 December 2026 (pre-UAT corrections)
- `GET /locations?sort=usage` adds `usage_count` and `last_used_at` and orders by use. `POST/PATCH /locations` normalise spacing and refuse a duplicate name, city and state with 422 `duplicate_location` (`details.existing_id`). No migration.


- `POST /drivers` with `create_login` and `email` no longer fails with a server error. The email is validated (unique among users when a new login is created) and is stored on the login, not on the driver record.
- `POST /drivers` refuses (422) a `user_id` that is not a driver member of the active company, and a `mobile` that already belongs to a non-driver member of the company. Nothing is created when it refuses.
- Business dates now follow the company timezone (default `Asia/Kolkata`): `GET /dashboard/operations` (`diesel_entries_today`, `trip_expenses_today`, `diesel_amount_mtd`), the default `as_of` of the payables and receivables reports, balance sheet and report-table defaults, and default entry dates for diesel, advances, compensation, receipts and opening balances. Explicit dates are used as sent. Stored timestamps stay UTC.

## Unreleased

- Platform MFA: `PLATFORM_MFA_REQUIRED=false` is now honoured in `local` and `staging`. `production` and every other environment always require MFA.

- `POST /attachments`: `attachable_id` must belong to the active company (404). Drivers may link only their own assigned trip, or a diesel entry or trip expense they may currently edit; vehicle expenses are refused (403).
- `POST /sync/attachments`: `parent_entity_type` is limited to `trip`, `diesel_entry`, `trip_expense`, `vehicle_expense` (422), with the same ownership rules. A parent id without a type is no longer stored on the attachment. No new migration.

## 0.23.31 — 4 December 2026

- `GET /trips` accepts `search` (trip number, vehicle registration, trip and load places). Drivers search their own trips only. No new migration.

## 0.23.30 — 4 December 2026

- New `POST /accounting/accounts/{account}/cash-kind`: marks a company asset ledger cash, petty cash or bank once; journals and mappings unchanged.
- `GET /auth/mobile/devices` adds `is_current`.
- Fixed: the scheduled `saas:process-subscription-states` run failed without a tenant context, so trials and paid periods never expired. No new migration.

## 0.23.29 — 4 December 2026

- `POST /accounting/payment-accounts` accepts only a matching cash, petty cash or bank ledger (422 `ineligible_ledger_account`). Eligibility uses the new `accounts.cash_kind`, not names.
- Accounts return `cash_kind`; `POST /accounting/accounts` accepts it for asset accounts.
- FASTag statement exports translate transaction types into the export language.
- Apply migration `2026_12_04_110000_account_cash_kind` and ship API and app together.

## 0.23.28 — 4 December 2026

- Party, pump and driver salary ledgers order same-day lines by posting sequence, not reference text. Running balances and exports follow the same order. No field changes.

## 0.23.27 — 4 December 2026

- Archived masters: `status=archived` on parties, fuel pumps, partners, vehicle groups, vehicle types, expense categories, locations, routes and materials (masters.manage), plus `POST /{resource}/{id}/restore` for each (422 `restore_conflict`). Ledgers and reports keep archived names (ADR-067).
- Reusing an archived category code, vehicle type, material or vehicle group name returns 422 instead of a server error.
- Driver pay accepts `from`, `to`, `type`; `salary_ledger` adds `opening_balance`, `closing_balance` and `months`.
- New report export type `driver_ledger`. Party and pump ledger exports honour `filters.q`.

## 0.23.26 — 4 December 2026

- Driver salary advances: `POST /accounting/drivers/{driver}/salary-advances` and `POST /accounting/driver-salary-advances/{id}/allocate` (ADR-066). New system account 1210.
- Driver pay (`/drivers/{driver}/compensation`, `/driver/compensation`) adds `salary_ledger`, `salary_advances` and `advance_allocated_amount` per salary record. Salary outstanding is payable less paid less allocated advance.
- Apply migration `2026_12_04_100000_driver_salary_advances` and ship API and app together.

## 0.23.25 — 4 December 2026

- New `POST /trips/{trip}/stops/{stop}/progress` and `POST|GET /trips/{trip}/stops/{stop}/evidence` (ADR-065). `GET /trips/{trip}/stops` adds `evidence` per stop and `can_record_progress`.
- Party credit: `outstanding` adds `as_of`, `overdue_total`, `missing_due_date_total`, `days_overdue`; party `receivables` adds `due_date`, `days_overdue`; receivable ageing adds `overdue_total` and `days_overdue`, and its default date is today in Asia/Kolkata.
- Party ledger adds `opening_balance`; with `from`, running and closing balances now include what happened before it. Party statement exports show that opening row.
- Party opening-balance post accepts an optional `due_date`.
- Yearly vehicle mileage adds `months` (12 actual monthly totals).

## 0.23.24 — 4 December 2026

- New `GET /trips/{trip}/fuel-readings`. A field omitted on POST now keeps its saved value instead of clearing it. Photo, full-tank entry, movement vehicle and trip ids must belong to the company and vehicle (422).
- `POST /driver-compensation/rates` refuses a driver of another company (422).
- GPS history: `observed_distance_m` is computed over the whole range and excludes poor accuracy, impossible speed, bad timestamps, location jumps, long gaps and sub-10 m noise (`config/gps.php` `distance`). It is `null` when no usable segment exists. New `distance_excluded` counts. Odometer distance is unchanged.

## 0.23.23 — 4 December 2026

- `DELETE /sync/attachments/{clientUuid}` discards the caller's own unused offline receipt.
- Sync `trip.create` and `trip_load.create` now validate the same fields as the online endpoints.
- Sync bootstrap adds `masters.drivers` for users who manage trips (empty for drivers).
- GPS: points captured before a session stopped are accepted when they arrive late.
- GPS: a driver sees only positions from their own sessions.

## 0.23.22 — 4 December 2026

- `PATCH`/`PUT /company/settings` is owner only (office staff 403).
- A locked or expired subscription refuses business writes on every tenant route (`subscription.records`); billing, support, notifications, company profile, memberships, exports, sync device and push stay open. New registrations are subscription-enforced. Past trial or period dates apply immediately. Existing `compatibility_open` companies are unchanged.
- Partner current `debit` above the payable balance, and a reversal that would make it negative, are refused with 422 `partner_balance_would_be_negative`. Historical rows are unchanged.
- Sync push now applies the online rules: role and own-trip permissions, driver expenses arrive `pending`, category, cancelled-trip and posted-settlement checks. Drivers can no longer push trip create, cancel or advances.
- Sync push accepts `payload.receipt_client_attachment_uuid` for diesel and trip expenses (upload through `/sync/attachments` first). Refusals that were reported as `failed` are now `rejected` with `sync_reference_missing` or `sync_validation_failed`.
- No migration.

## 0.23.21 — 3 December 2026

- Partner current `payment` above the payable balance is refused with 422 `partner_payment_exceeds_balance`, including concurrent requests.
- New driver advance, settlement and daily/trip compensation journals carry the trip's vehicle. Posted journals are unchanged; monthly salary stays unallocated.
- New `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all` (in-app only). A platform ticket reply creates a `support_reply` notice for the company.
- `POST /support/tickets` and `.../replies` honour `Idempotency-Key`.
- `POST /subscription/trial` ignores `trial_days`: the plan version decides the length.
- `GET /subscription/usage`, `/invoices`, `/payments/{uuid}` now need `subscription.read` or settings access (drivers 403).
- Subscription payload adds `plan_name`. No migration.

## 0.23.20 — 3 December 2026

- `GET /reports/tables/{type}` adds `partners`, `investments`, `profit_sharing` (as of `to_date`; capital read access required).
- `vehicles` and `groups` summaries add `unallocated_income`, `unallocated_expense`, `company_profit` from the books (vehicles: unfiltered view only).
- `expenses` adds non-trip rows with `state` `not_in_books` (vehicle expense records) or `in_books`, and summary keys for each. The lists are not added together.
- `POST /report-exports` adds `partner_current_statement` (`scope_id` = current account) and `distribution_run` (`scope_id` = run).
- Capital transactions, partner current transactions and vehicle acquisitions honour `Idempotency-Key`.
- No migration.

## 0.23.19 — 3 December 2026

- `GET /reports/tables/{type}`: trips, vehicles, groups, profit_loss, annual, diesel, expenses, driver_pay, cash_flow, trial_balance, balance_sheet. Trip contribution, recognized income and recorded profit or loss are separate keys.
- `POST /report-exports` accepts `table_{type}` (with `filters`) and `capital_statement` (`scope_id` = capital account). Table exports need report read access. PDF negative amounts no longer carry a leading apostrophe.
- `PATCH /accounting/payment-accounts/{id}`; names are unique per company; archived accounts refuse new postings (`payment_account_archived`). Reversals still post.
- `payment_terms_days` on a party or pump now sets the due date of new receivables and diesel payables. Empty means no due date. Existing rows are unchanged.
- `GET|POST /accounting/fastag-accounts/{id}/balance-checks`: evidence-based provider balance, no journal.
- Migration `2026_12_03_120000_terms_due_dates_and_fastag_balance_checks`.

## 0.23.18 — 3 December 2026

- `PATCH /accounting/fastag-accounts/{id}`: name, provider, tag, status `active|closed`. A closed wallet refuses new postings and statement uploads (`fastag_account_closed`).
- Receipt and pump-payment allocate and reverse, and party/pump opening-balance post, honour `Idempotency-Key` (replay returns the first response; `/submissions/{key}/cancel` settles it).
- `GET /accounting/party-receipts` and `/pump-payments`: `from`, `to`, `q` (name or reference), `page`, `per_page`; rows carry `party_name`/`fuel_pump_name`; response adds `has_more`.
- Ageing items and unallocated rows carry names and dates.
- Payment account statement adds `opening_balance`, orders by accounting date, and a `from` filter now carries the earlier balance forward (previously started at zero).
- `POST /report-exports` accepts `party_ledger`, `pump_ledger`, `payment_account_statement`, `fastag_statement` (`scope_id`, optional `from_date`/`to_date`); needs the matching ledger read permission as well as export permission.

## 0.23.17 · 3 December 2026

- Fixed: a recharge refund now lowers the FASTag wallet statement balance (`signed_amount` is negative) and is netted out of `balance_reconciliation.refunds`, matching the 1300 ledger. It previously raised both.

- FASTag toll, aggregate toll and refund honour `Idempotency-Key`. New `GET /accounting/fastag/vehicle-toll-report`.
- Statement import: a custom `column_map` sent to preview is kept for validation; date and amount columns are required (`fastag_statement_mapping_incomplete`); `validate` accepts `dry_run`; rows without date or amount are issues; rows already imported are `duplicate_row`; a file is refused only when the same content was already staged; a staged import cannot be re-mapped.
- Reconciliation: only unreconciled toll rows can be matched or posted; a manual entry matches one row; aggregate allocation counts earlier allocations; approved matches cannot be reviewed; rejecting frees the rows. Staged rows add `statement_import_id`, `source_row`, `link`; list filters by `statement_import_id`.

## 0.23.16 · 3 December 2026

- Drivers can no longer create compensation entries (403). Drivers read odometer logs and fuel mileage only for their assigned vehicle.
- Multiple partial advance returns, each with its own journal; accepted after posting with `payment_account_id`. New `POST /accounting/driver-advance-settlements/{id}/reverse`. Migration `2026_12_03_110000_advance_return_journals`.
- Loan disbursement, EMI, Cash Credit drawdown, repayment and interest honour `Idempotency-Key`. New `POST /accounting/loan-payments/{id}/classify` for a pending EMI. EMI now refuses negative parts and principal above outstanding (`loan_principal_exceeds`).
- New `POST /submissions/{key}/cancel` to settle an unconfirmed money entry. Posting a trip advance honours `Idempotency-Key`.
- Loan payment history adds `kind` (`payment` or `disbursement`).

## 0.23.15 · 3 December 2026

- Trip expenses have `approval_status` (`pending`, `approved`, `rejected`) and `rejection_reason`. Driver claims start pending. New `POST /trip-expenses/{id}/approve|reject`; list filter `approval_status`. Totals, profit and settlement count approved only. Existing rows are approved. Migration `2026_12_03_100000_trip_expense_approval`.
- Posted or settled expenses cannot be changed or removed; drivers cannot change a decided one.
- Advance settlement: adds `pending_expense_amount`, `rejected_expense_amount`, `unused_advance_amount`, `posting_status`. Returns cannot exceed the unused advance and accept an idempotency key. Posting is refused with pending expenses or unposted advances. Reimbursement needs a posted settlement and cannot exceed what is payable.
- One compensation entry per trip and driver; salary periods of a driver cannot overlap.
- New `GET /driver/compensation` and `GET /drivers/{driver}/compensation`; compensation entries add `posting_status`, `paid_amount`; advances add `posting_status`.
- `GET /trip-expenses` adds `totals` (`pending_amount`, `approved_amount`, `rejected_amount`); trip list rows add `load_places` (load origin and destination names only). Salary and compensation payments honour `Idempotency-Key`.

## 0.23.14 — 2026-12-03 (team management, invitations, archive restore, trip replay)

Breaking: inviting an email or mobile that already has a login now creates an `invited` membership with no access until the person accepts. A newly created login is still active at once. A suspended member may be invited again.

New: `GET /memberships/team`, `PATCH`/`DELETE /memberships/{membership}` (owner only, `422 last_owner`); `GET /memberships/invitations`, `POST .../{membership}/accept|decline`; `POST /drivers/{driver}/restore`; `POST /vehicle-groups/{vehicleGroup}/members/{member}/end`. `GET /vehicles?status=archived` and `GET /drivers?employment_status=archived` list archived records to `masters.manage`. Restoring ends open assignments and applies subscription limits. `POST /trips/{trip}/loads` and `/stops` honour `Idempotency-Key`. A driver can no longer list stops of another driver's trip. Editing or deleting a stop on a closed trip returns 422 instead of 500.

## 0.23.13 — 2026-12-03 (replay-safe uploads)

`POST /attachments`, `POST /vehicles/{vehicle}/documents` and `POST /drivers/{driver}/documents` honour `Idempotency-Key`. The request is compared by its fields and file contents: the same key and file returns the stored result, a different one returns `409 idempotency_conflict`. Requests without the header behave as before.

## 0.23.12 — 2026-12-03 (restart-safe FASTag recharge, account creation keys, statement totals)

Breaking: `client_uuid` is now required on FASTag recharge and the amount must be unsigned with at most two decimals. Repeating a key with the same terms returns the original (previously `422 fastag_client_uuid_duplicate`); different terms return `409 idempotency_conflict`. New `GET /accounting/fastag-accounts/{fastagAccount}/recharges/{clientUuid}` and `POST .../cancel`. The recharge payload adds `company_id`, `client_uuid`, `fastag_account_id`, `payment_account_id`, `transaction_date`. Vehicle loan, cash credit facility and FASTag account creation honour `Idempotency-Key`. Payment account statement lines add `source_type`; the statement adds `total_debit` and `total_credit`. Party receivables add `trip_number`.

## 0.23.11 — 2026-12-03 (settlement replay, allocation and driver mileage corrections)

Breaking: `client_uuid` is now required on party receipt and pump payment create and allocate. Repeating a key returns the original; different terms return `409 idempotency_conflict`. New `GET /accounting/{party-receipts|pump-payments}/{clientUuid}` and `POST .../{clientUuid}/cancel` (`posting_not_found`, `posting_cancelled`). Amounts must be unsigned with at most two decimals, and each allocation must be positive. Reversing a receipt now also reverses its later allocation journals. Drivers reach fuel mileage preview, result and readings only for their own assigned trip.

## 0.23.10 — 2026-11-29 (platform report exports)

`GET /platform/reports` returns company growth, subscription lifecycle, contracted MRR, outstanding SaaS invoices, plan usage, upcoming expirations, and aggregate fleet, trip, and support counts. `GET /platform/reports/export` downloads that report as Excel or PDF. Tenant ledgers are not included. `GET /platform/audit-events` accepts `from`, `to`, and `actor`.

## 0.23.9 — 2026-11-29 (in-app notifications and support tickets)

Platform notifications are stored in the app. `GET /platform/notifications` lists them with an unread count. Read state is per platform user. Mark one read or mark all read. The subscription command writes expiry reminders from the saved reminder days. Invoice issue writes a payment-pending notification. Subscription status changes write a lifecycle notification. Email, SMS, and push are not sent.

Company owners and office staff open and reply to tickets at `/support/tickets`. Another company's ticket is not visible. Drivers are refused. Super admin and support list, search, reply, set priority and status, and resolve. Support remains read-only on every other platform write.

## 0.23.8 — 2026-11-29 (feature catalog edits and platform settings)

`POST /platform/saas/features` updates an engineering-defined code. An unknown code is rejected. Availability stays the catalog value, and a saved description, category, sort order, or active flag is not reset by the next read. Existing subscription snapshots are not rewritten. An inactive feature cannot be newly granted. A subscription that already includes it still reports that code.

`GET` and `PUT /platform/settings` store the default currency, timezone, and reminder days. Currency must be INR. Live gateway, proration, grace, repeat trial, and automatic renewal charges cannot be turned on.

## 0.23.7 — 2026-11-29 (dashboard growth, revenue, and plan usage)

`GET /platform/dashboard` adds company creation by month, paid invoice totals by month, contracted MRR by plan, and current plan subscription and resource usage. The date range applies to company growth and paid invoice totals. Contracted MRR stays the current active price snapshot. Invoice PDFs use the plan version stored on the invoice.

## 0.23.6 — 2026-11-29 (platform invoice directory and PDF)

`GET /platform/saas/invoices` and `GET /platform/saas/payments` page across companies. Search matches the invoice number, payment reference, company name, or company code. Status filters the page. Paid, pending, and outstanding totals are grouped by currency and ignore the current page. `GET /platform/saas/invoices/{invoice}/pdf` downloads that invoice. A manual payment still uses the invoice total, and a pending attempt blocks another payment.

## 0.23.5 — 2026-11-29 (invoice lines and plan-change price direction)

`GET /platform/saas/companies/{company}/billing` includes each invoice's lines. There is still no invoice download route.

A plan-change request compares the target price with the subscription price for the same billing cycle and currency. A higher price is an upgrade and a lower price is a downgrade. A mismatched label, a missing price, a different currency, or an equal price is rejected. Proration stays blocked.

A manual payment is rejected when the invoice already has a succeeded, verified, paid, or pending attempt.

## 0.23.4 — 2026-11-29 (local platform MFA opt-out)

`PLATFORM_MFA_REQUIRED=false` skips the platform MFA gate only when `APP_ENV=local`. Production and tests still require setup and verification. MFA secrets, recovery codes, and the setup and verify routes are unchanged.

## 0.23.3 — 2026-11-29 (company search and contact)

`GET /platform/companies` accepts `search` and `status`. Search matches name, code, legal name, contact email, and contact mobile. `POST /platform/companies` accepts optional `contact_name`, `contact_email`, and `contact_mobile`. Omitted contact fields copy the owner.

## 0.23.2 — 2026-11-29 (plan version keeps omitted settings)

`POST /platform/saas/plans/{plan}/versions` copies an omitted price, limit, trial, currency, or feature list from the current version. Send null to clear a price or limit. Trial days are required when the trial is enabled. A price with more than two decimal places is a validation error. Existing subscriptions keep the version they already reference.

## 0.23.1 — 2026-11-29 (company onboarding fields and manual payment lock)

`POST /platform/companies` accepts optional `legal_name`, `locale` (`en`, `hi`, `gu`), `plan_id`, `start_mode` (`trial` or `paid`) and `billing_interval`. The owner is a tenant user with that language, and onboarding is marked complete. `PATCH` accepts `legal_name` and `locale`.

A manual payment locks the invoice and succeeds only while it is `issued` and has no succeeded payment. A second payment returns `saas_invoice_already_paid`.

## 0.23.0 — 2026-11-29 (platform company edit and subscription billing)

Added, super admin only:

- `PATCH /platform/companies/{company}` updates name, timezone, city, address and contact fields.
- `POST /platform/saas/companies/{company}/trial` and `/assign`.
- `POST /platform/saas/subscriptions/{subscription}/cancel`, `/renew` and `/invoices`.
- `POST /platform/saas/companies/{company}/plan-change-requests` for upgrade or downgrade. Apply stays on the existing company-scoped route.
- `POST /platform/saas/invoices/{invoice}/manual-payment` marks the invoice paid and activates a pending subscription. No tenant journal is posted.

## 0.22.0 — 2026-11-28 (Super Admin C3.3: roles, MFA recovery, platform passwords) · awaiting approval

**Breaking:** `POST /auth/platform/mfa/setup` creates a pending secret; the current authenticator stays active until confirm. For an enrolled account it needs a verified session plus `password` and `code` (authenticator or recovery code). `confirm` returns ten `recovery_codes`, once.

**Breaking (platform accounts only):** passwords need at least 12 characters on invitation acceptance, change and reset. `POST /me/password` needs a cookie session that passed MFA (`403 mfa_required`) and ends the account's other sessions. Tenant rules are unchanged.

Added: `POST /auth/platform/mfa/recovery`, `GET|POST /auth/platform/mfa/recovery-codes`, `GET /platform/roles`, `PATCH /platform/users/{user}/role`, `POST /platform/users/{user}/mfa/reset`.

A pending migration answers `503 database_not_migrated`. MFA `confirm` and `verify` require exactly six digits. Setup discards an earlier unconfirmed secret.

Requires migration `2026_11_28_200000_c33_platform_mfa_recovery`. Release the backend and the Super Admin together.

## 0.21.0 — 2026-11-28 (Super Admin C3.2: platform users, invitations, sessions) · accepted for progression, not released

**Breaking:** MFA is mandatory for every platform account. Platform routes answer `403 mfa_setup_required` until an authenticator is set up, and `403 mfa_required` until it is verified **in the same browser session** (12 hours). Platform sign-in now always returns `mfa_required: true`, with `mfa_setup_required`. The session response adds `mfa_setup_required`. A bearer token cannot pass platform MFA.

**Breaking:** `POST /auth/platform/mfa/setup` answers `409 mfa_verification_required` when an authenticator is enrolled and this session has not verified it. The three MFA routes are rate limited.

Added (super admin only, reads included): `GET /platform/users`, `POST /platform/users/{user}/deactivate` and `/activate`, `GET /platform/sessions`, `POST /platform/users/{user}/sessions/revoke` and `/sessions/{sessionKey}/revoke`, `GET|POST /platform/invitations`, `POST /platform/invitations/{invitation}/resend` and `/revoke`.

Added (public, rate limited): `POST /auth/platform/invitations/inspect` and `/accept`.

Requires migration `2026_11_28_180000_c32_platform_invitations` and `SUPER_ADMIN_URL`. Release the backend and the Super Admin together.

## 0.20.0 — 2026-11-28 (Super Admin C3.1: platform roles, plan-change binding, invoice link) · approved

Release the backend and the Super Admin together.

This is the first contract version to include the unversioned 27–28 November entries below.

**Breaking:** `POST /platform/saas/plan-change-requests/{changeRequest}/apply` now answers `410 route_replaced` and applies nothing. Use `POST /platform/saas/companies/{company}/plan-change-requests/{changeRequest}/apply`. It applies a pending or approved request only for its own company (`404 plan_change_not_found` otherwise) and its current subscription (`409 subscription_changed`), and needs no tenant context (B1-S1).

**Breaking:** every `/platform` route now checks the platform role. `super_admin` may read and write. `support` may only read; writes answer `403 platform_role_forbidden`. A platform account without a role answers `403 platform_role_missing` (ADR-058).

Added: `saas_invoice_id` (nullable integer) on each payment in the platform company billing history (B1-S2).

No migration.

## Transfer cancellation · 28 November 2026

Added `POST /accounting/payment-account-transfers/{clientUuid}/cancel` (`cancelPaymentAccountTransfer`). A cancelled `client_uuid` can never post; the transfer POST and the status lookup answer `409 transfer_cancelled`. A posted transfer stays posted and is reported as `posted`. No migration (ADR-057).

## Transfer status lookup · 28 November 2026

Added `GET /accounting/payment-account-transfers/{clientUuid}` (`getPaymentAccountTransferByClientUuid`). Read-only. `404 transfer_not_found` means no transfer in the company has that `client_uuid` at the time of the read (ADR-056). No migration.

## Transfer replay correction · 28 November 2026

**Breaking:** `POST /accounting/payment-account-transfers` now requires `client_uuid`. `transfer_date` must be `YYYY-MM-DD`, and `amount` must be an unsigned decimal string with at most 12 integer and 2 decimal digits.

Fixed: transfers with the same accounts, date and amount shared one journal, so only one movement reached the ledger. Each new `client_uuid` now posts its own journal. A repeated request returns the original transfer. Concurrent requests post once. Requires migration `2026_11_28_120000_a2_transfer_client_uuid` (ADR-055).

## Driver scope approval · 28 November 2026

Driver expense reads require authorship and current trip assignment. Driver diesel reads include fills covered by a historical assignment. Diesel and expense writes require current authorization. A missing or inactive driver profile denies operational access. [Verification](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## Driver scope correction · 27 November 2026

Driver diesel and trip-expense lists return zero rows and a zero total for an unlinked membership. Detail reads deny out-of-scope rows. The operations dashboard counts use the same assignment restrictions. [Driver scope](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## 0.19.5 — 2026-11-26 (Phase 9 — mobile read contracts)

- Added `GET /accounting/vehicle-fixed-expenses` (`getAccountingVehicleFixedExpenses`). Default status is `draft`. The list requires `expenses.post` and does not post a journal.
- Added `GET /driver-compensation/rates` (`getDriverCompensationRates`). Effective dates and historical rows are included. Suggested seed defaults are INR 900.00 and INR 1400.00 and are not written by the read. Drivers see only their own rates plus company defaults.
- Added `GET /fuel-tank-movements` (`getFuelTankMovements`). Opening and closing litres are null unless the trip fuel reading is known.
- Added `GET /mileage-reports/fleet` (`getMileageReportsFleet`). `basis` is required and is either `actual` or `estimated`. The bases are not combined. No default measurement method is applied. `cross_month_allocation_policy` remains `pending`.
- FASTag reversal was not added. Refunds remain `POST /accounting/fastag-accounts/{fastagAccount}/refunds` (ADR-053).
- Supported operation count is 397.

## 0.19.4 — 2026-11-26 (Phase 8C — platform dashboard reads)

- Added read-only platform routes: `GET /platform/dashboard`, `GET /platform/company-status-counts`, `GET /platform/saas/subscriptions`, `GET /platform/saas/company-summaries`, and `GET /platform/audit-events/{auditEvent}`.
- Dashboard revenue is contracted MRR from the newest subscription per company. Only `active` rows with a stored price snapshot and interval are included. A yearly snapshot is divided by 12 with half-up decimal rounding. Currencies are not converted. Provider `test` is reported as synthetic and is excluded from verified payments.
- Subscription directory counts are independent of the current page. `renewal_available` is false. Company status and subscription status stay separate. A company with no subscription is `none`, not active.
- Audit responses redact secret-like metadata keys and omit IP address and user agent. Stored audit rows are unchanged. Billing payment responses no longer include request or verified payloads.
- `GET /platform/saas/plans` adds `subscriber_count` for the platform plan list. Index `saas_sub_status_period_idx` supports period lookups.
- Live gateway, automatic renewal charges, proration, grace, and repeat trials stay off (ADR-052).

## 0.19.3 — 2026-11-26 (Phase 8B — subscription, billing, and audit response schemas)

- No new routes. Company subscription, usage, lifecycle events, billing history, trial extension, suspend, reactivate, enforcement, and plan-change apply now have response schemas.
- Amounts stay decimal strings. A null usage limit means unlimited. `subscription` is null when the company has none.
- `GET /platform/audit-events` documents `page`, `per_page`, and the audit event resource. There is still no update or delete.
- Provider payloads may exist on payment attempts. Clients must not render them. Provider `test` is the synthetic test provider.

## 0.19.2 — 2026-11-25 (Phase 8A — plan and catalog response schemas)

- No new routes. `GET/POST /platform/saas/plans`, `PATCH /platform/saas/plans/{plan}`, and `POST /platform/saas/plans/{plan}/versions` now document plan, version, decimal price, limit, and entitlement-snapshot fields.
- `GET /platform/saas/plans` includes `current_version` and `versions`. Null resource limits mean unlimited. A duplicate plan code returns Laravel validation instead of a database error.
- Feature list and upsert responses are documented. Catalog-planned features still cannot be sold (ADR-048).

## 0.19.1 — 2026-11-25 (Phase 7 — Super Admin contract details)

- No new routes. Response schemas for the Super Admin foundation: platform login, session, logout, MFA, preferences, company list/detail/lifecycle, and health.
- `PlatformCreateCompanyRequest` matches `Platform\CompanyController::store` (optional `status`). It is separate from public `RegisterCompanyRequest`.
- `LaravelValidationError` documents Laravel's 422 `{ message, errors }` body, which is distinct from `ApiError`.
- Company list documents `page` and `per_page`.

## 0.19.0 — 2026-11-25 (Phase 7-PRE — OpenAPI completeness)

- Documented the 136 implemented `/api/v1` operations that 0.18.0 omitted. The specification now has 388 operations, one per supported route, each with a unique `operationId`.
- Added `DecimalString`, `NullableDecimalString` and `ApiSuccess` so money and fuel quantities stay strings.
- No new business routes, no schema change, no live bank or payment gateway.
- Catalog-planned features (`fastag.auto_sync`, `fastag.live_sync`, `eta.provider`, `fastag.gps_reconciliation`, `fastag.balance_alerts`) can no longer be promoted or sold by editing the feature row (ADR-048).
- Route coverage is enforced by `tests/Feature/Contract/OpenApiRouteCoverageTest.php`. Exemptions: `docs/openapi.exemptions.json`.
- Quoted error descriptions that YAML was splitting on commas. Replaced OAS 3.0 `nullable: true` with OpenAPI 3.1 type arrays. Public operations (`health`, registration, password reset, platform and mobile login, test payment webhook) declare `security: []`. HMAC on the test webhook is not a Sanctum scheme.

## 0.18.0 — 2026-11-25 (Phase 6.3 — Trip fuel mileage)

- Parent-trip fuel mileage preview/result/calculate; optional tank readings on complete
- Methods: tank_balance, full_tank_to_full_tank, purchased_fuel_estimate (no unapproved default)
- Vehicle mileage settings, weighted reports (monthly/yearly/driver), warnings
- Fuel tank movements (transfer/drain) with client_uuid idempotency
- Round-trip report contract 1.1 includes `fuel_mileage`
- Feature `mileage.trip` available; FASTag `fastag.auto_sync` corrected to planned; `fastag.sync.synthetic` for test adapters
- ADR-047; no expense journals from consumed litres

## 0.17.0 — 2026-11-25 (Phase 6.2B — FASTag statement import / sync / reconcile)

- Statement import XLSX/CSV: upload, preview, validate/stage (private storage; no auto journals)
- Mapping profiles (`generic_v1` EN/HI/GU); sync engine for verified test connections
- Reconciliation list/suggest/allocate-aggregate/review/approve; wallet balance reconciliation
- Permissions: `fastag.import`, `fastag.reconcile`
- Features: `fastag.statement_import` available; synthetic `fastag.auto_sync` + trip suggestion available; balance_alerts + gps_reconciliation planned
- ADR-046; live bank APIs still disabled (Phase 6.2C / B-FASTAG-01)

## 0.16.0 — 2026-11-25 (Phase 6.2A — FASTag multi-bank foundation)

- Extended FASTag accounts: wallet_scope, opening_balance_known, optional connection/provider
- Aggregate tolls + refunds; source/granularity/funding_source on transactions
- Provider catalog, optional connections (verify/disconnect/discover/retrieve), vehicle mappings
- Synthetic test provider only; live bank APIs disabled; retrieve creates zero journals
- Reconciliation/GPS matching contracts (no auto-match)
- Features: `fastag.multi_provider` available; auto_sync/trip_matching/balance_alerts/gps_reconciliation planned
- ADR-045

## 0.15.0 — 2026-11-25 (Phase 6.1 — GPS tracking backend)

- GPS consents, sessions (start/pause/resume/stop), batch location ingest, fleet latest/history, trip route, configuration
- Tables: `gps_tracking_consents`, `gps_tracking_sessions`, `gps_location_points`, `gps_vehicle_latest_locations`, `gps_tracking_events`
- Permissions: `gps.read`, `gps.track`, `gps.history`, `gps.manage` (staff does not auto-receive GPS)
- Feature `gps.tracking` → available; planned `eta.provider` remains non-operational (including compatibility mode)
- Private broadcast contracts + polling fallback; live WebSocket not claimed deployed
- Retention purge command disabled until policy approved
- ADR-044; mobile handoff in `MOBILE_GPS_HANDOFF.md`

## 0.14.0 — 2026-11-25 (Phase 6 — SaaS subscriptions & entitlements)

- Feature catalog, dynamic plans/versions, company subscriptions, invoices, test payments
- Company APIs under `/subscription/*`; platform APIs under `/platform/saas/*`
- Entitlement + quota middleware on vehicle/driver/user creates
- Sync bootstrap returns entitlement snapshot; push rejects expired with pending-ops preserved
- Scheduler `saas:process-subscription-states` (hourly)
- Live gateway / grace / proration / repeat-trial / auto-renew charges blocked pending policy
- ADR-043; GPS was still planned at Phase 6 gate (promoted in 0.15.0)

## 0.13.0 — 2026-11-25 (Phase 5 — Offline sync protocol)

- Sync devices: `POST/DELETE /sync/devices`
- Bootstrap / pull / push / operation lookup / conflicts / attachment upload
- Protocol 1.0: durable cursors, operation UUID idempotency, entity maps, tombstones
- Offline allowlist only (no journals/settlements/closing/distribution via sync)
- Driver commercial fields stripped from bootstrap/pull
- Subscription entitlement hooks documented; billing not implemented
- Docs: `OFFLINE_SYNC_ARCHITECTURE.md`, `SYNC_API_CONTRACT.md`, conflict/security/attachment/mobile/subscription handoffs
- ADR-042

## 0.12.1 — 2026-11-25 (Phase 4G.1 — Cash Credit, online toll, operational import, Indic PDF)

- Cash Credit facilities: limit, verified opening utilized, drawdown, principal repayment, actual interest (5310) once; GL 2510 liability.
- Online toll payments (`direct_online`, `liability_settlement`) with duplicate prevention; FASTag wallet path unchanged.
- Daily/vehicle expenses: `expenses.enter` (staff) vs `expenses.post` (owner); payment_date; multiple same-day rows.
- Import `commit-operational` (no journals); duplicate SHA warning; workbook profile detection improved.
- PDF exports embed Noto Sans Gujarati/Devanagari (OFL); OTL fallback when mPDF GPOS unsupported.
- Safeguards preserved: closing/distribution/capitalization/loan_breakdown/import_financial_posting_blocked.

## 0.12.0 — 2026-11-25 (Phase 4G — Excel import staging + day clarifications)

- Inclusive trip day counting via `departure_date`/`return_date` (company timezone); same-day=1; Mon–Wed=3; no 7-day cap.
- Salaried daily allowance explicitly additive to monthly salary (`additive_to_monthly_salary` on quotes).
- Excel import batches: private upload, parse, validate, preview, identity mappings, approve.
- `POST .../attempt-apply` → `import_financial_posting_blocked` (no journals from Excel).
- Permissions: `import.preview` (owner/staff), `import.approve_post` (owner).
- ADR-040. Prior closing/distribution/capitalization/EMI blockers unchanged.

## 0.11.0 — 2026-11-25 (Phase 4F — Reports, monthly closing, exports)

- Monthly vehicle / group / company P&L, annual profit & distribution, cash flow, trial balance, balance-sheet foundation, monthly readiness.
- Monthly closing workflow: prepare → validate → calculate → review; finalize returns `closing_policy_blocked` while DR-A16 open.
- Private XLSX (`phpoffice/phpspreadsheet`) and PDF (`mpdf/mpdf`) exports with tenant-scoped download.
- Permissions: `reports.read`, `reports.export`, `accounting.close`, `accounting.review`, `accounting.reopen`.
- Postman collection added under `postman/`.
- Safeguards preserved: distribution posting, capitalization, loan breakdown pending, closing policy blocked.

## 0.10.0 — 2026-11-25 (Phase 4E — Loans, FASTag, driver accounting)

- Vehicle loans: create, disburse, EMI payments; unknown P/I → `loan_breakdown_pending`.
- FASTag accounts: recharge (Dr 1300), toll (Dr 5030 / Cr 1300), statement.
- Driver salary history + accrual + partial payment (no double expense).
- Daily compensation accrue/pay via 5110/5120 and 2110 (B-DRV-03; ADR-037 rates).
- Driver advance issue/settlement/reimbursement journals (ADR-031).
- Vehicle fixed operating expenses; financial readiness report.
- Permissions: `loans.*`, `fastag.*`, `driver_salary.*`, `driver_advances.*`, `driver_settlements.manage`.
- Distribution posting remains blocked.

## 0.9.0 — 2026-11-24 (Phase 4D — Distribution engine)

- Configurable distribution schemes (vehicle / vehicle_group) with effective-dated versions and stages.
- Multi-stage BCMath calculation: direct %, remuneration-then-residual, equal split; signed negatives preserved.
- Immutable run snapshots + beneficiary totals; lock-snapshot without journals.
- `POST .../attempt-post` → `distribution_posting_policy_blocked` until DR-A01/A09/A16/A17/A18 + month close.
- Permissions: `distribution.schemes.read|manage`, `distribution.runs.finalize` (drivers denied; staff cannot manage).
- V2.1 design / subscription / GPS requirements documented (no frontend or GPS/billing implementation).

## 0.8.0 — 2026-11-24 (Phase 4C — Capital & acquisition)

- Partner capital accounts + capital transactions (opening/contribution/withdrawal/adjustment) with journals.
- Partner current accounts + transactions (GL 2400) — distinct from capital equity.
- Vehicle acquisitions capture investment basis; capitalize endpoint blocked (`capitalization_policy_blocked`) until DR-A11.
- Permissions: `capital.read`, `capital.manage` (drivers denied).

## 0.7.0 — 2026-11-24 (Phase 4B — Ledgers & payments)

- Party ledger, outstanding, receivables; party receipts with partial allocation and reverse.
- Pump ledger, outstanding, payables; pump payments with allocation/reverse; diesel entry post (credit/cash).
- Explicit `POST /accounting/trip-loads/{id}/recognize`; automatic recognition remains blocked (DR-A05/A06).
- Payment account statements + account transfers (no income/expense).
- Receivables/payables/ageing/unallocated reports.
- Tables: `receivables`, `payables`, `party_receipts`, `pump_payments`, `payment_allocations`, `payment_account_transfers`.
- Drivers denied; cross-company allocation rejected.

## 0.6.0 — 2026-11-24 (Phase 4A — Accounting foundation)

- `Money` upgraded to BCMath (T-04).
- Chart of accounts CRUD + idempotent system seed (`POST /accounting/accounts/seed`).
- Journal entry list/show + authorized reverse (no unrestricted journal create).
- Accounting periods ensure/list/lock; closed-period posting guard.
- Payment accounts (cash/bank) linked to GL.
- Reconciliation report (`GET /accounting/reconciliation`).
- Permissions: `accounting.read|manage|reverse|reconcile` (drivers denied).
- Source-level financial posting idempotency (`financial_source_postings`).

## 0.4.0 — 2026-11-24 (Phase 3 — Operational API)

- Trips CRUD + lifecycle: `assign` / `start` / `complete` / `verify` / `cancel`, status history, advances.
- Trip profit preview (`freight − trip diesel − trip expenses`) — `reports.profit.read` only; no partner distribution.
- Diesel entries CRUD + verify; server-side `amount = litres × rate` snapshot; rate override requires reason; no pump ledgers.
- Trip expenses + vehicle expenses CRUD.
- Vehicle odometer logs + full-tank fuel mileage endpoint.
- `Idempotency-Key` on create POSTs (company + user scoped).
- Dashboard operations summary; driver-scoped `/driver/trips|diesel-entries|trip-expenses`.
- `POST /attachments` with optional attachable morph + purpose.
- Overlapping trips are not hard-blocked (documented as B-09).

## 0.3.0 — 2026-11-24 (Phase 2 — Master data)

- Tenant masters under `/api/v1`: vehicles, vehicle-types, drivers, parties, fuel-pumps, partners, expense-categories, locations, routes, materials.
- Vehicle driver assign/unassign + assignment history; registration number normalization and company-scoped uniqueness.
- Fuel pump rate history + applicable rate for a datetime; rates are append-only.
- Vehicle partnership configuration (atomic) with active profit shares totaling 100%; draft incomplete configs allowed.
- Private vehicle/driver document upload + authorized download; document expirations (default 30 days).
- `GET /masters/dropdowns` lightweight options for mobile/forms.
- Expense category system defaults seeded on company registration (idempotent).
- Opening balance fields stored on party/pump masters only (no ledger posting yet).

## 0.2.1 — 2026-11-24 (Phase 1 completion)

- `POST /me/password` — authenticated change password (revokes other device tokens).
- Tenant `GET/PATCH /company`, `POST/GET /company/logo`, branch CRUD under `/company/branches`.
- Platform `POST /platform/companies/{id}/activate|suspend|reactivate` with member token revocation on suspend.
- `GET /platform/audit-events` — paginated platform audit feed.
- `account.active` middleware blocks disabled/suspended users and destroys current credentials.
- Mobile Sanctum token expiration default 30 days (`SANCTUM_TOKEN_EXPIRATION_MINUTES`).

## 0.2.0 — 2026-11-24 (Phase 1)

- Authentication: platform cookie session login/logout/session; mobile bearer login/logout; device list/revoke.
- MFA setup/confirm/verify for platform admins (TOTP).
- Password forgot/reset via email or mobile identifier.
- Company self-registration and platform company onboarding.
- `/me`, preferences, memberships list/select/invite.
- Tenant `company/settings` (isolation proving ground).
- Login identifier: email **or** mobile.

## 0.1.0 — 2026-11-24 (Phase 0)

- Added `GET /api/v1/health`.
- Established success/error envelope conventions.
- Published OpenAPI 3.1 skeleton.
