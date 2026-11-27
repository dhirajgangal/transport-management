# Mobile module implementation matrix

Audit A, 27 November 2026. Each module was traced from its route to the component, handler, API call and field mapping in source.

**Implementation:** *implemented in source* (complete path wired) / *partial* / *placeholder* / *missing* / *incorrect* (wired but produces a wrong request or effect) / *policy blocked* / *provider blocked*.

**Evidence:** *source* = inspected in this audit; *logic* = Jest helper test exists; *component* = mounted render test; *API (backend probe)* = the earlier audit exercised the endpoint through the Laravel kernel, not through the mobile app; *native* = device or emulator run. "Unverified" means no evidence beyond source. **No module has component or native evidence.** Coverage does not mean acceptance.

| # | Module | Route → component | API | Implementation | Evidence | Issues |
|---|---|---|---|---|---|---|
| 1 | Login | `app/login.tsx` → `LoginScreen` | `POST /auth/mobile/login` | Implemented in source; forgot password is a notice only | source, logic (session flow) | A-SEC-05 |
| 2 | Session restore / expired | `app/index.tsx` → `sessionStore.restore` | `GET /me` | Implemented in source for launch; partial during use | source, logic | A-SEC-02 |
| 3 | Company selection / switch | `app/companies.tsx` → `CompanySelectScreen` | `POST` select membership | Partial: login-time only, no in-app switch, no failure handling | source | A-FUNC-05, A-SEC-01 |
| 4 | Role navigation | `app/(app)/_layout.tsx`, `navigation/shell.ts` | — | Implemented in source (tabs by role, screen-level guards) | source, logic | A-SEC-06 |
| 5 | Owner dashboard | `(app)/home` → `OwnerDashboard` | `/vehicles?per_page=1`, `/dashboard/operations`, `/subscription/current`, `/accounting/reports/receivables`, `/trips` | Implemented in source; income and preliminary result stay unavailable by design | source | A-UI-02, A-ARCH-02 |
| 6 | Staff / driver home | same component | `/trips` recent | Partial: modules plus recent trips only; no staff tasks or driver-specific home | source | A-FUNC-12 |
| 7 | More / profile / settings | `(app)/more` → `ProfileScreen` | — | Partial: password, devices, notifications and help are notices | source | A-I18N-02 |
| 8 | Language / theme | `app/language.tsx`, `app/theme.tsx` | `PATCH` preferences | Implemented in source | source (grep), logic (theme, locale) | — |
| 9 | Subscription | `app/subscription.tsx` → `SubscriptionScreen` | `/subscription/current` | Implemented in source (read-only); live payment is provider blocked | source (grep) | — |
| 10 | Vehicles | `(app)/vehicles/*` → `MasterList`, `MasterDetail`, `MasterForm` | `/vehicles`, restore, assignments, documents, partnerships | Implemented in source with defects | source, logic (paths, shares) | A-FUNC-03, A-FUNC-07, A-I18N-01 |
| 11 | Drivers | `(app)/drivers/*` → master components, `DriverSections` | `/drivers`, rates, documents, `create-login` | Implemented in source with defects | source, logic | A-FUNC-03, A-SEC-04 |
| 12 | Parties | `(app)/parties/*` | `/parties` | Implemented in source (CRUD); no ledger from the party screen | source | A-FUNC-07 |
| 13 | Fuel pumps and rates | `(app)/fuel/*`, `PumpRates` | `/fuel-pumps`, `/fuel-pumps/{id}/rates` | Implemented in source | source | A-UI-01 |
| 14 | Partners and partnerships | `(app)/partners/*`, `PartnershipPanel` | `/partners`, `/vehicles/{id}/partnerships` | Partial: at most two shares per save | source, logic (100.00 rule) | A-FUNC-03 |
| 15 | Supporting masters | `(app)/masters/[kind]/*` | types, categories, locations, routes, materials | Implemented in source; detail uses list scan | source | A-FUNC-08 |
| 16 | Documents / expiry | `DocumentsPanel`, `masters/expirations.tsx` | documents, `/attachments/{id}/download`, `/documents/expirations` | Implemented in source | source, logic (cache names) | A-FUNC-04, A-I18N-01 |
| 17 | Trip list | `(app)/trips` → `TripList` | `GET /trips` | Implemented in source (status filter, paging) | source, logic (paths, totals) | A-FUNC-12, A-SEC-01 |
| 18 | Trip create / edit | `(app)/trips/new`, `[id]/edit` → `TripForm` | `POST /trips`, `PATCH /trips/{id}` | Implemented in source; chips plus text dates | source, logic, API (backend probe) | A-UI-01 |
| 19 | Trip lifecycle | `TripDetail` actions | assign, start, complete, verify, cancel; driver start and complete | Implemented in source with defects | source, logic (transitions), API (backend probe) | A-FUNC-09, A-FIN-03 |
| 20 | Ordered loads | `TripDetail` add-load | `POST /trips/{id}/loads` | **Incorrect**: no party per load | source, API (backend probe reproduced 422) | A-FUNC-01 |
| 21 | Advances / settlement | `TripDetail`, `accounts/settlement.tsx` | `/trips/{id}/advances`, `/advance-settlement` | Partial: cash only; settlement by typed trip ID | source, logic | A-FIN-06, A-FUNC-02 |
| 22 | Compensation quote / entries / accrual | `TripDetail` quote, `accounts/compensation.tsx` → `EntryForm` | `/driver-compensation/quote`, `/trips/{id}/compensation-entries`, accrue | Partial: entries by typed trip ID; accrue unguarded | source, logic (no local 900/1400) | A-FUNC-02, A-FIN-03 |
| 23 | Mileage preview | `TripDetail` | `/trips/{id}/fuel-mileage/preview?method=` | Partial: no error handling; raw method text; methods kept separate (B-MILE preserved) | source, logic | A-FUNC-04, A-I18N-01 |
| 24 | Diesel | `(app)/diesel/*` → `DieselScreens` | `/diesel-entries`, `/driver/diesel-entries`, `/attachments` | Implemented in source with defects | source, logic | A-FUNC-06, A-SEC-06 |
| 25 | Trip expenses | `(app)/expenses/*` → `ExpenseScreens` | `/trip-expenses`, `/driver/trip-expenses`, `/attachments` | Partial: trip and load typed as IDs | source, logic | A-FUNC-02, A-FUNC-06 |
| 26 | Accounts home | `(app)/accounts` → `AccountsHome` | receivables, payables, unallocated reports | Implemented in source (permission-built menu) | source (grep), logic | — |
| 27 | Chart / journals / periods / payment accounts | `RecordList` routes | `/accounting/*` lists | Partial: one page, generic rows | source | A-FUNC-10, A-I18N-02 |
| 28 | Party / pump ledgers | `accounts/party`, `pump` → `LedgerScreen` | `/accounting/parties/{id}/ledger`, `/fuel-pumps/{id}/ledger` | Implemented in source (selection by dropdown, date filters) | source (partial read) | — |
| 29 | Receipts / pump payments | `EntryForm` receipt, payment | `/accounting/party-receipts`, `/pump-payments` | Partial: allocation by typed ID | source, logic (allocation decision), API (backend probe for receipt) | A-FIN-02, A-FIN-05 |
| 30 | Transfers | `EntryForm` transfer | `/accounting/payment-account-transfers` | Partial: two unlabelled chip rows | source | A-UI-01, A-FIN-05 |
| 31 | Loans / EMI | `accounts/loans`, `EntryForm` loan, emi | `/accounting/vehicle-loans`, `/{id}/payments` | Partial: loan creation without a key; EMI target typed | source, logic (pending split) | A-FIN-02, A-FIN-03 |
| 32 | Salary payment | `EntryForm` salary-pay | `/driver-compensation-entries/{id}/payments` | Partial: entry typed as ID | source | A-FIN-02 |
| 33 | Cash credit | `accounts/cash-credit`, `EntryForm` cash-credit, drawdown, repay, interest | facility routes | Partial / **incorrect** interest mode inference; shared interest allocation policy blocked (B-19) | source | A-FIN-04, A-FIN-02 |
| 34 | Capital / acquisitions | `accounts/capital`, `acquisitions`, `EntryForm` capital | capital routes | Partial; capitalization and distribution policy blocked (B-14, B-03) | source, logic | A-FIN-05 |
| 35 | Fixed expenses | `accounts/fixed`, `EntryForm` fixed | `/vehicle-fixed-expenses/enter` | Partial: draft entry only; posting policy blocked (B-21) | source, logic | — |
| 36 | FASTag wallets / recharge / toll | `accounts/fastag`, `StatementScreen`, `EntryForm` | `/fastag-accounts`, recharges, toll-transactions, statement | **Incorrect** recharge target; statement without rows | source, logic (wallet effect, unwired) | A-FIN-01, A-FUNC-10 |
| 37 | FASTag aggregate / refund | `EntryForm` aggregate, refund | aggregate-tolls, refunds | Partial: wallet typed; funding source fixed | source | A-FIN-02, A-FIN-06 |
| 38 | FASTag statement import | `accounts/fastag-imports.tsx` | `/accounting/fastag/statement-imports` | Partial: unguarded upload; live bank provider blocked (B-FASTAG-01) | source | A-FIN-03 |
| 39 | FASTag reconciliation | `accounts/fastag-reconciliation.tsx` | suggest-individual, approve `create_journal: false` | Partial: typed staged ID; duplicate approve possible; toll reversal policy blocked (ADR-053) | source | A-FIN-02, A-FIN-03 |
| 40 | Offline SQLite | `database/*` | — | Partial: plaintext schema; inserts refused | source, logic (recording double) | A-OFF-01, A-OFF-03 |
| 41 | Sync protocol 1.0 | `sync/*`, `app/offline.tsx` | `/sync/*` (none called) | **Partial: logic only, no transport** | source, logic | A-OFF-02 |
| 42 | Owner finance tab | `(app)/finance.tsx` | — | Placeholder (hidden, owner-only empty state) | source | A-CQ-01 |
| 43 | GPS / advanced mileage | — | — | Missing by gate; policy blocked (Phase 6, B-MILE-01/02) | — | — |
| 44 | Distribution / monthly close | — | — | Missing by gate; policy blocked (B-02, B-03, B-08, B-16) | logic (flags closed) | — |
| 45 | Live payment / FASTag banks | — | — | Provider blocked | logic (flags closed) | — |

## Counts

45 modules: **17 implemented in source** (rows 1, 4, 5, 8–13, 15–19, 24, 26, 28), **21 partial**, **3 incorrect** (rows 20, 33, 36: loads without party, recharge target, cash-credit interest mode), **1 placeholder** (row 42), **2 missing by gate and policy blocked** (rows 43, 44), **1 provider blocked** (row 45). Implemented in source still carries the listed defects. Rows 8, 9, 26 and 28 were read only in part or by search.

Native evidence: **0 of 45**. Component tests: **0 of 45**.
