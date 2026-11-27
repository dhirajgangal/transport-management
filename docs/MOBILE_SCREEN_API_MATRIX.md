# Mobile screen API matrix

Unique screens: **176** (V2.1 CSV 147, V2.2 new 29, V2.2 updated 14). V2.2 PNG files generated: **0**.

Partner is not a separate mobile login. Company screens are owner and staff. Driver screens are the assigned driver only.

A screen is `API_READY` only when this phase checked the response fields or the screen has no server call. A route that merely exists stays `PARTIAL`.

| Status | Count |
|--------|------:|
| API_READY | 20 |
| PARTIAL | 141 |
| BLOCKED_CLIENT_DECISION | 8 |
| BLOCKED_PROVIDER | 7 |

| Screen | Source | Readiness | Operations | Blockers | Design |
|--------|--------|-----------|------------|----------|--------|
| welcome | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/welcome.png |
| onboarding-operations | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/onboarding-operations.png |
| onboarding-offline | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/onboarding-offline.png |
| language | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/language.png |
| login | v2.1 | API_READY | mobileLogin | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/login.png |
| registration | v2.1 | API_READY | registerCompany | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/registration.png |
| forgot-password | v2.1 | API_READY | passwordForgot | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/forgot-password.png |
| reset-password | v2.1 | API_READY | passwordReset | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/reset-password.png |
| company-switch | v2.1 | API_READY | listMemberships, selectMembership | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/company-switch.png |
| profile | v2.1 | API_READY | getMe | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/profile.png |
| settings | v2.1 | PARTIAL | getMe | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/settings.png |
| notifications | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/notifications.png |
| owner-dashboard | v2.1 | PARTIAL | GET /vehicles (total only), GET /dashboard/operations (active_trips only), GET /subscription/current | Recognised income and outstanding collection are not in those payloads. Sample amounts are not shown. | TransportPro_Mobile_UI_V2_1/screens/company/light/owner-dashboard.png |
| staff-dashboard | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/staff-dashboard.png |
| vehicles | v2.1 | PARTIAL | GET /vehicles | Kit chips for running, empty and service are not vehicle statuses. Client filters are all, active and inactive. | TransportPro_Mobile_UI_V2_1/screens/company/light/vehicles.png |
| vehicle-detail | v2.1 | PARTIAL | GET /vehicles/{id}, GET assignments, GET/POST documents, GET/POST partnerships, POST assign-driver, POST unassign-driver | km/L is not on the vehicle resource. Loan and FASTag rows stay closed. | TransportPro_Mobile_UI_V2_1/screens/company/light/vehicle-detail.png |
| vehicle-form | v2.1 | PARTIAL | POST /vehicles, PATCH /vehicles/{id} | Ownership is required by the API and is on the form. Registration uniqueness is server-side. | TransportPro_Mobile_UI_V2_1/screens/company/light/vehicle-form.png |
| vehicle-groups | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/vehicle-groups.png |
| group-form | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/group-form.png |
| drivers | v2.1 | PARTIAL | GET /drivers | Filters are all, active and on leave. | TransportPro_Mobile_UI_V2_1/screens/company/light/drivers.png |
| driver-form | v2.1 | PARTIAL | POST /drivers, PATCH /drivers/{id} | Salary posting is not on this form. Suggested 900/1400 are not written as the stored rate. | TransportPro_Mobile_UI_V2_1/screens/company/light/driver-form.png |
| driver-detail | v2.1 | PARTIAL | GET /drivers/{id}, GET /driver-compensation/rates, GET/POST documents, POST create-login | Read-only rate history. No salary or trip settlement. | TransportPro_Mobile_UI_V2_1/screens/company/light/driver-detail.png |
| parties | v2.1 | PARTIAL | GET /parties | No dedicated party-list PNG. List follows the pump/driver card pattern. No ledger. | TransportPro_Mobile_UI_V2_1/screens/company/light/party-form.png |
| party-form | v2.1 | PARTIAL | POST /parties, PATCH /parties/{id} | Opening balance is a master field, not a ledger posting. | TransportPro_Mobile_UI_V2_1/screens/company/light/party-form.png |
| pumps | v2.1 | PARTIAL | GET /fuel-pumps | Status filters match the kit. | TransportPro_Mobile_UI_V2_1/screens/company/light/pumps.png |
| pump-form | v2.1 | PARTIAL | POST /fuel-pumps, PATCH /fuel-pumps/{id}, GET/POST /fuel-pumps/{id}/rates | Rate history uses effective_at. No pump payment. | TransportPro_Mobile_UI_V2_1/screens/company/light/pump-form.png |
| partners | v2.1 | PARTIAL | GET /partners | Server list filter is status and search. Partner type is displayed, not a query parameter. | TransportPro_Mobile_UI_V2_1/screens/company/light/partners.png |
| partner-form | v2.1 | PARTIAL | POST /partners, PATCH /partners/{id} | A partner row does not create an owner login. No capital posting. | TransportPro_Mobile_UI_V2_1/screens/company/light/partner-form.png |
| masters | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/masters.png |
| team | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/team.png |
| team-invite | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/team-invite.png |
| documents | v2.1 | PARTIAL | GET /documents/expirations, GET /attachments/{id}/download | Download uses the bearer token. Files are not stored in SQLite. | TransportPro_Mobile_UI_V2_1/screens/company/light/documents.png |
| document-upload | v2.1 | PARTIAL | POST /vehicles/{id}/documents, POST /drivers/{id}/documents | JPG, PNG, WEBP, PDF. Size limit is the server config. | TransportPro_Mobile_UI_V2_1/screens/company/light/document-upload.png |
| trips | v2.1 | PARTIAL | GET /trips?status=&page= | No search parameter exists. Status chips use the API statuses. The kit search box and sample TRP-001 are not used. Pagination total is `meta.pagination.total`. | TransportPro_Mobile_UI_V2_1/screens/company/light/trips.png |
| create-trip | v2.1 | PARTIAL | POST /trips with Idempotency-Key | Vehicle and driver are both sent or both omitted. Dates are YYYY-MM-DD. Freight is omitted for a driver. | TransportPro_Mobile_UI_V2_1/screens/company/light/create-trip.png |
| trip-detail | v2.1 | PARTIAL | GET /trips/{id}, GET status-history, POST assign/start/complete/verify/cancel | Drivers start and complete only. Verified and cancelled trips are not edited. | TransportPro_Mobile_UI_V2_1/screens/company/light/trip-detail.png |
| load-form | v2.1 | PARTIAL | POST /trips/{id}/loads | Ordered by sequence. Freight hidden from drivers. | TransportPro_Mobile_UI_V2_1/screens/company/light/load-form.png |
| freight-calc | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/freight-calc.png |
| trip-stops | v2.1 | PARTIAL | GET /trips/{id} includes stops when the API returns them | Stop editing is not a separate screen. | TransportPro_Mobile_UI_V2_1/screens/company/light/trip-stops.png |
| stop-form | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/stop-form.png |
| fuel-entry | v2.1 | PARTIAL | GET/POST /diesel-entries, POST /attachments | Rate is left blank so the server snapshots the pump rate. Amount is displayed from the response. | TransportPro_Mobile_UI_V2_1/screens/company/light/fuel-entry.png |
| expenses | v2.1 | PARTIAL | GET /trip-expenses | Categories come from dropdowns. Amount is a decimal string. Allocation stays trip. | TransportPro_Mobile_UI_V2_1/screens/company/light/expenses.png |
| party-ledger | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/party-ledger.png |
| receivables | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/receivables.png |
| freight-recognition | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/freight-recognition.png |
| receipt-form | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/receipt-form.png |
| receipt-allocation | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/receipt-allocation.png |
| pump-ledger | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/pump-ledger.png |
| pump-payment | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/pump-payment.png |
| pump-allocation | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/pump-allocation.png |
| payment-accounts | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/payment-accounts.png |
| bank-statement | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/bank-statement.png |
| account-transfer | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/account-transfer.png |
| opening-balance | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/opening-balance.png |
| unallocated-payments | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/unallocated-payments.png |
| ageing | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/ageing.png |
| payment-reversal | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/payment-reversal.png |
| capital-ledger | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/capital-ledger.png |
| capital-contribution | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/capital-contribution.png |
| capital-withdrawal | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/capital-withdrawal.png |
| capital-allocation | v2.1 | BLOCKED_CLIENT_DECISION | — | B-14 | TransportPro_Mobile_UI_V2_1/screens/company/light/capital-allocation.png |
| acquisitions | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/acquisitions.png |
| acquisition-form | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/acquisition-form.png |
| acquisition-detail | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/acquisition-detail.png |
| acquisition-cost | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/acquisition-cost.png |
| partner-current | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/partner-current.png |
| partner-paid | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/partner-paid.png |
| ownership | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/ownership.png |
| distribution-schemes | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/distribution-schemes.png |
| distribution-config | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/distribution-config.png |
| distribution-preview | v2.1 | BLOCKED_CLIENT_DECISION | — | B-03 | TransportPro_Mobile_UI_V2_1/screens/company/light/distribution-preview.png |
| loss-preview | v2.1 | BLOCKED_CLIENT_DECISION | — | B-08 | TransportPro_Mobile_UI_V2_1/screens/company/light/loss-preview.png |
| loans | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/loans.png |
| loan-form | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/loan-form.png |
| emi-payment | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/emi-payment.png |
| salary | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/salary.png |
| driver-advance | v2.1 | PARTIAL | GET /trips/{id}/advances, GET /trips/{id}/advance-settlement | Requires trips.commercial.read. Hidden for a driver login. No return or journal posting. | TransportPro_Mobile_UI_V2_1/screens/company/light/driver-advance.png |
| advance-issue | v2.1 | PARTIAL | POST /trips/{id}/advances | Initial or additional. Idempotency-Key. An advance is not stored as an expense. | TransportPro_Mobile_UI_V2_1/screens/company/light/advance-issue.png |
| reports | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/reports.png |
| round-trip-report | v2.1 | PARTIAL | GET /trips/{id}/round-trip-report | Requires reports.profit.read. Server totals are shown. Shared costs are not multiplied by load count. Staff without that permission do not receive it. | TransportPro_Mobile_UI_V2_1/screens/company/light/round-trip-report.png |
| vehicle-profit | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/vehicle-profit.png |
| monthly-closing | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/monthly-closing.png |
| annual-report | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/annual-report.png |
| report-export | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/report-export.png |
| excel-import | v2.1 | BLOCKED_CLIENT_DECISION | postImportBatches | B-18 | TransportPro_Mobile_UI_V2_1/screens/company/light/excel-import.png |
| import-preview | v2.1 | BLOCKED_CLIENT_DECISION | postImportBatchesByImportBatchPreview | B-18 | TransportPro_Mobile_UI_V2_1/screens/company/light/import-preview.png |
| dashboard | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/dashboard.png |
| assigned-trips | v2.1 | PARTIAL | GET /trips scoped to the driver | Same status filters. Freight is stripped. The kit search box is not a server parameter. | TransportPro_Mobile_UI_V2_1/screens/driver/light/assigned-trips.png |
| start-trip | v2.1 | PARTIAL | POST /driver/trips/{id}/start | Odometer start. Drivers cannot verify. | TransportPro_Mobile_UI_V2_1/screens/driver/light/start-trip.png |
| active-trip | v2.1 | PARTIAL | GET /trips/{id}, POST /driver/trips/{id}/complete | End odometer is required by the API. | TransportPro_Mobile_UI_V2_1/screens/driver/light/active-trip.png |
| add-load | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/add-load.png |
| optional-freight | v2.1 | BLOCKED_CLIENT_DECISION | — | B-05 | TransportPro_Mobile_UI_V2_1/screens/driver/light/optional-freight.png |
| route-stops | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/route-stops.png |
| stop-update | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/stop-update.png |
| fuel-entry | v2.1 | PARTIAL | GET /driver/diesel-entries or GET /diesel-entries, POST /driver/diesel-entries | Own entries only. | TransportPro_Mobile_UI_V2_1/screens/driver/light/fuel-entry.png |
| expense-categories | v2.1 | PARTIAL | GET /masters/dropdowns expense_categories | Trip classification only for a driver. IDs are not hardcoded. | TransportPro_Mobile_UI_V2_1/screens/driver/light/expense-categories.png |
| expense-more | v2.1 | PARTIAL | POST /driver/trip-expenses | Name and description are sent when the category requires them. | TransportPro_Mobile_UI_V2_1/screens/driver/light/expense-more.png |
| expense-form | v2.1 | PARTIAL | POST /driver/trip-expenses, POST /attachments | Parent trip. Optional trip_load_id is traceability only. | TransportPro_Mobile_UI_V2_1/screens/driver/light/expense-form.png |
| expense-repeat | v2.1 | PARTIAL | POST /driver/trip-expenses | The server allows another row. Idempotency-Key prevents an accidental duplicate of the same submit. | TransportPro_Mobile_UI_V2_1/screens/driver/light/expense-repeat.png |
| garage-expense | v2.1 | PARTIAL | POST /driver/trip-expenses | Uses the configured category, not a fixed id. | TransportPro_Mobile_UI_V2_1/screens/driver/light/garage-expense.png |
| other-expense | v2.1 | PARTIAL | POST /driver/trip-expenses | Description and amount are free text fields on the same form. | TransportPro_Mobile_UI_V2_1/screens/driver/light/other-expense.png |
| travel-fare | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/travel-fare.png |
| greasing | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/greasing.png |
| receipt-photo | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/receipt-photo.png |
| photo-preview | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/photo-preview.png |
| trip-history | v2.1 | PARTIAL | GET /trips/{id}/status-history | Shown on the trip detail. | TransportPro_Mobile_UI_V2_1/screens/driver/light/trip-history.png |
| driver-profile | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/driver-profile.png |
| sync-conflict | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/sync-conflict.png |
| empty-state | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/empty-state.png |
| error-state | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/error-state.png |
| success-state | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/success-state.png |
| access-denied | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/access-denied.png |
| period-locked | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/period-locked.png |
| loading-state | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/loading-state.png |
| live-tracking | v2.1 | BLOCKED_PROVIDER | getGpsVehiclesByVehicleLatest, postGpsLocationsBatch | B-GPS-03 | TransportPro_Mobile_UI_V2_1/screens/company/light/live-tracking.png |
| fleet-live-map | v2.1 | BLOCKED_PROVIDER | getGpsVehicles | B-GPS-03 | TransportPro_Mobile_UI_V2_1/screens/company/light/fleet-live-map.png |
| tracking-history | v2.1 | PARTIAL | getGpsTripsByTripRoute, getGpsVehiclesByVehicleHistory | — | TransportPro_Mobile_UI_V2_1/screens/company/light/tracking-history.png |
| tracking-offline | v2.1 | PARTIAL | getGpsSessionsCurrent | — | TransportPro_Mobile_UI_V2_1/screens/company/light/tracking-offline.png |
| location-sharing | v2.1 | BLOCKED_CLIENT_DECISION | postGpsConsents, postGpsSessions | B-GPS-02 | TransportPro_Mobile_UI_V2_1/screens/driver/light/location-sharing.png |
| own-route | v2.1 | BLOCKED_PROVIDER | getGpsTripsByTripRoute | B-GPS-03 | TransportPro_Mobile_UI_V2_1/screens/driver/light/own-route.png |
| location-denied | v2.1 | API_READY | — | — | TransportPro_Mobile_UI_V2_1/screens/driver/light/location-denied.png |
| subscription | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription.png |
| plan-selection | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/plan-selection.png |
| trial-start | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/trial-start.png |
| trial-ending | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/trial-ending.png |
| subscription-checkout | v2.1 | BLOCKED_PROVIDER | postSubscriptionCheckout | B-SaaS-02 | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-checkout.png |
| subscription-payment-pending | v2.1 | BLOCKED_PROVIDER | getSubscriptionPaymentsByUuid | B-SaaS-02 | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-payment-pending.png |
| subscription-active | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-active.png |
| subscription-expired | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-expired.png |
| plan-usage | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/plan-usage.png |
| subscription-invoices | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-invoices.png |
| subscription-change | v2.1 | BLOCKED_CLIENT_DECISION | postSubscriptionPlanChangeRequests | B-SaaS-03 | TransportPro_Mobile_UI_V2_1/screens/company/light/subscription-change.png |
| tenant-access-restricted | v2.1 | PARTIAL | — | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/tenant-access-restricted.png |
| M22-CC-01 | v2.2_new | PARTIAL | getAccountingCashCreditFacilities | B-19 | missing; nearest company/loans |
| M22-CC-02 | v2.2_new | PARTIAL | postAccountingCashCreditFacilities | B-19 | missing; nearest company/loan-form |
| M22-CC-03 | v2.2_new | PARTIAL | getAccountingCashCreditFacilitiesByCashCreditFacility | B-19 | missing; nearest company/bank-statement |
| M22-CC-04 | v2.2_new | PARTIAL | postAccountingCashCreditFacilitiesByCashCreditFacilityDrawdowns, postAccountingCashCreditFacilitiesByCashCreditFacilityPrincipalRepayments, postAccountingCashCreditFacilitiesByCashCreditFacilityInterestCharges, listPaymentAccounts | B-19 | missing; nearest company/emi-payment |
| M22-DC-01 | v2.2_new | API_READY | getDriverCompensationRates, postDriverCompensationRates | — | missing; nearest company/masters |
| M22-DC-02 | v2.2_new | PARTIAL | getAccountingDriversByDriverSalaryHistory, postAccountingDriversByDriverSalaryHistory | B-05 | missing; nearest company/driver-detail |
| M22-DC-03 | v2.2_updated | PARTIAL | getTripsByTripCompensationEntries, postTripsByTripCompensationEntries, postDriverCompensationQuote, postAccountingDriverCompensationEntriesByCompensationEntryAccrue, postAccountingDriverCompensationEntriesByCompensationEntryPayments | — | TransportPro_Mobile_UI_V2_1/screens/company/light/compensation-approval.png |
| M22-DC-04 | v2.2_new | PARTIAL | getAccountingDriversByDriverFinancialLedger, getAccountingDriversByDriverSalaryHistory | — | missing; nearest company/salary |
| M22-DC-05 | v2.2_updated | PARTIAL | postDriverCompensationQuote, getTripsByTripCompensationEntries, postTripsByTripCompensationEntries | B-05 | TransportPro_Mobile_UI_V2_1/screens/driver/light/compensation.png |
| M22-DC-06 | v2.2_updated | PARTIAL | accrueDriverSalary, postAccountingDriverSalaryRecordsByDriverSalaryRecordPayments, getAccountingDriversByDriverSalaryHistory | — | TransportPro_Mobile_UI_V2_1/screens/company/light/salary-entry.png |
| M22-DA-01 | v2.2_updated | PARTIAL | getTripsByTripAdvanceSettlement, listTripAdvances, postTripsByTripAdvanceReturns, postAccountingTripsByTripAdvanceSettlementsPost | B-11 | TransportPro_Mobile_UI_V2_1/screens/company/light/advance-settle.png |
| M22-DA-02 | v2.2_new | PARTIAL | postAccountingDriverAdvanceSettlementsByDriverAdvanceSettlementReimbursementPayments, listPaymentAccounts | B-11 | missing; nearest company/pump-payment |
| M22-DA-03 | v2.2_updated | PARTIAL | listTripAdvances | B-05, B-11 | TransportPro_Mobile_UI_V2_1/screens/driver/light/advance-summary.png |
| M22-VE-01 | v2.2_updated | PARTIAL | postAccountingVehicleFixedExpensesEnter, createVehicleExpense, listExpenseCategories, uploadAttachment | B-21 | TransportPro_Mobile_UI_V2_1/screens/company/light/expense-entry.png |
| M22-VE-02 | v2.2_new | API_READY | getAccountingVehicleFixedExpenses, postAccountingVehicleFixedExpensesByVehicleFixedExpensePost | B-21 | missing; nearest company/expenses |
| M22-FT-01 | v2.2_updated | PARTIAL | listFastagAccounts | B-FASTAG-01 | TransportPro_Mobile_UI_V2_1/screens/company/light/fastag.png |
| M22-FT-02 | v2.2_new | PARTIAL | createFastagAccount, getAccountingFastagProviders | — | missing; nearest company/fastag |
| M22-FT-03 | v2.2_new | PARTIAL | getAccountingFastagAccountsByFastagAccountStatement, getAccountingFastagAccountsByFastagAccountVehicleMappings | — | missing; nearest company/bank-statement |
| M22-FT-04 | v2.2_new | PARTIAL | postAccountingFastagVehicleMappings | — | missing; nearest company/group-form |
| M22-FT-05 | v2.2_updated | PARTIAL | postAccountingFastagAccountsByFastagAccountTollTransactions, postAccountingFastagAccountsByFastagAccountAggregateTolls, postAccountingFastagAccountsByFastagAccountRecharges, postAccountingFastagAccountsByFastagAccountRefunds | B-02 | TransportPro_Mobile_UI_V2_1/screens/company/light/fastag-entry.png |
| M22-FT-06 | v2.2_new | PARTIAL | postAccountingOnlineTollPayments | B-20 | missing; nearest company/pump-payment |
| M22-FT-07 | v2.2_new | BLOCKED_PROVIDER | getAccountingFastagProviders, getAccountingFastagConnections, postAccountingFastagConnections | B-FASTAG-01 | missing; nearest company/payment-accounts |
| M22-FT-08 | v2.2_new | BLOCKED_PROVIDER | postAccountingFastagConnectionsByConnectionVerify, getAccountingFastagConnectionsByConnectionCapabilities, getAccountingFastagConnectionsByConnectionDiscoverAccounts, postAccountingFastagConnectionsByConnectionRetrieveTransactions, postAccountingFastagConnectionsByConnectionSync, getAccountingFastagSyncRuns, postAccountingFastagConnectionsByConnectionDisconnect | B-FASTAG-01 | missing; nearest shared/offline-sync |
| M22-FT-09 | v2.2_new | PARTIAL | getAccountingFastagStatementImports, postAccountingFastagStatementImports | B-FASTAG-03 | missing; nearest company/excel-import |
| M22-FT-10 | v2.2_new | PARTIAL | getAccountingFastagStatementMappingProfiles, postAccountingFastagStatementImportsByStatementImportPreview | B-FASTAG-03 | missing; nearest company/import-preview |
| M22-FT-11 | v2.2_new | PARTIAL | getAccountingFastagStatementImportsByStatementImport, postAccountingFastagStatementImportsByStatementImportValidate | B-FASTAG-03 | missing; nearest company/import-preview |
| M22-FT-12 | v2.2_new | PARTIAL | getAccountingFastagReconciliation, postAccountingFastagReconciliationSuggestIndividualByStaged, getAccountingFastagReconciliationContract | B-FASTAG-03 | missing; nearest company/unallocated-payments |
| M22-FT-13 | v2.2_new | PARTIAL | postAccountingFastagReconciliationAllocateAggregate | — | missing; nearest company/receipt-allocation |
| M22-FT-14 | v2.2_new | PARTIAL | postAccountingFastagReconciliationByReconciliationReview, postAccountingFastagReconciliationByReconciliationApprove | B-02 | missing; nearest shared/sync-conflict |
| M22-FT-15 | v2.2_new | PARTIAL | getAccountingFastagAccountsByFastagAccountBalanceReconciliation | B-FASTAG-01 | missing; nearest company/payment-accounts |
| M22-FM-01 | v2.2_updated | PARTIAL | postDriverTripsByTripComplete, completeTrip, uploadAttachment, postSyncAttachments, driverListDieselEntries | B-MILE-01 | TransportPro_Mobile_UI_V2_1/screens/driver/light/trip-completion.png |
| M22-FM-02 | v2.2_updated | PARTIAL | completeTrip, verifyTrip, getTripsByTripFuelMileage, getTripsByTripRoundTripReport | B-MILE-01 | TransportPro_Mobile_UI_V2_1/screens/company/light/trip-verify.png |
| M22-FM-03 | v2.2_new | PARTIAL | postTripsByTripFuelReadings, listDieselEntries, uploadAttachment | B-MILE-01 | missing; nearest driver/fuel-entry |
| M22-FM-04 | v2.2_new | API_READY | getFuelTankMovements, postFuelTankMovements | — | missing; nearest company/fuel-entry |
| M22-FM-05 | v2.2_new | PARTIAL | getTripsByTripFuelMileagePreview, getTripsByTripFuelMileage, postTripsByTripFuelMileageCalculate, getGpsTripsByTripRoute | B-MILE-01 | missing; nearest company/round-trip-report |
| M22-FM-06 | v2.2_updated | PARTIAL | getVehiclesByVehicleMileageReport, vehicleFuelMileage, getMileageReportsFleet | B-MILE-01, B-MILE-02 | TransportPro_Mobile_UI_V2_1/screens/company/light/mileage-report.png |
| M22-FM-07 | v2.2_new | PARTIAL | getVehiclesByVehicleMileageReportMonthly, getVehiclesByVehicleMileageReportYearly | B-MILE-02 | missing; nearest company/annual-report |
| M22-FM-08 | v2.2_new | PARTIAL | getDriversByDriverMileageReport | B-MILE-01 | missing; nearest company/driver-detail |
| M22-FM-09 | v2.2_new | PARTIAL | getVehiclesByVehicleMileageSettings, putVehiclesByVehicleMileageSettings | B-MILE-01 | missing; nearest company/vehicle-form |
| M22-FM-10 | v2.2_new | PARTIAL | getVehiclesByVehicleMileageWarnings | — | missing; nearest shared/notifications |
| M22-FM-11 | v2.2_updated | PARTIAL | listDieselEntries, vehicleFuelMileage, listOdometerLogs | — | TransportPro_Mobile_UI_V2_1/screens/company/light/fuel-history.png |
| M22-SH-01 | v2.2_updated | PARTIAL | postSyncPush, getSyncOperationsByUuid, getSyncConflicts, postSyncConflictsByConflictResolve | — | TransportPro_Mobile_UI_V2_1/screens/shared/light/offline-sync.png |
| M22-SH-02 | v2.2_updated | PARTIAL | getSubscriptionEntitlements, getSubscriptionCurrent | B-SaaS-02 | TransportPro_Mobile_UI_V2_1/screens/company/light/feature-locked.png |

Full request, response, permission, entitlement, offline, attachment, and error fields are in `docs/mobile-screen-readiness.json`.

## Mobile Phase 4 routes in the app

These rows use the existing contract. Status stays PARTIAL until a device screenshot is compared with the V2.1 reference. Live bank routes stay unused.

| Screen | Status | API |
|--------|--------|-----|
| Accounts home | PARTIAL | `GET /accounting/reports/receivables`, `payables`, `unallocated` |
| Chart, journals, periods, payment accounts | PARTIAL | `GET /accounting/accounts`, `journal-entries`, `periods`, `payment-accounts` |
| Transfer | PARTIAL | `POST /accounting/payment-account-transfers` |
| Party and pump ledgers | PARTIAL | `GET /accounting/parties/{id}/ledger`, `GET /accounting/fuel-pumps/{id}/ledger` |
| Receipts and pump payments | PARTIAL | `POST /accounting/party-receipts`, `POST /accounting/pump-payments` |
| Loans, cash credit, capital, acquisitions | PARTIAL | Existing list and create routes. Capitalize, distribution, and shared interest are not called |
| FASTag wallet, recharge, toll, import, staged rows | PARTIAL | Account, recharge, toll, statement-import, and reconciliation reads. Live sync and toll reversal are not called |
| Compensation and settlement | PARTIAL | Compensation entries, accrue, salary payment, and `GET /trips/{id}/advance-settlement` |
| EMI, cash credit movement, aggregate toll, refund | PARTIAL | Existing post routes. Interest is not split across vehicles. Approve sends `create_journal: false` |
| Offline sync | PARTIAL | Protocol 1.0 client. Inserts refused until SQLCipher is verified |

