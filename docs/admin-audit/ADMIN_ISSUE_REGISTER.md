# Super Admin A1 issue register

2026-11-28 · Original A1 evidence (line numbers refer to the audited revision) · Paths below start at `super-admin/src/`. Severity reflects operator impact. The evidence establishes client behavior. Server acceptance and production incidents were outside A1.

## C1 disposition

28 November 2026. C1 completed the company, subscription and billing workflows that existing APIs support. Paths start at `super-admin/src/`. All six findings are client defects, corrected with regressions in `test/companyBillingWorkflows.test.tsx`.

| ID | Priority | Finding | Correction and regression |
|---|---|---|---|
| C1-01 | High | Activate and reactivate posted on the first click with no confirmation. Their errors were never shown; only suspend displayed one. A 422 `invalid_state` from reactivate left the page unchanged without explanation. | One named dialog for all three actions shows the server message and stays open for a retry. The regression rejects, then retries, a reactivation. |
| C1-02 | High | The subscription page guarded double confirmation inside the mutation. A blocked click returned early, which TanStack Query counts as success. That closed the dialog and refreshed while the first request was still outstanding. A missing subscription or invalid input also returned as success. The suspend dialog had no guard. | Both pages guard at the click and release on settle. Preconditions throw. Regressions send one POST for two confirmations and keep the rejection visible. |
| C1-03 | Medium | The suspend reason was unbounded (server maximum 500), untrimmed and kept after success. | Over-limit reasons are rejected before sending. The reason is trimmed and cleared on success. |
| C1-04 | Medium | Trial extension sent any text through `Number()`: `7.5` stayed fractional and text became `null`. Enable enforcement stayed enabled after enforcement was on. The state displayed `true` or `false`. | Only whole days from 1 to 365 are sent, with a localized message otherwise. The enforcement action is disabled when on, and the state reads On or Off. |
| C1-05 | Medium | Billing search and status controls were inert. A successful empty history showed Unavailable, the same class of error as A1-08. | Search and filters apply to the returned records. A note appears at the 100-record limit. Empty and no-match states are distinct. |
| C1-06 | Low | Service and access labelled the subscription row Plan, unlike V2.1, and repeated the data-scope value as its own label. | Subscription row links to the subscription. Data scope has its own label. This changes an approved baseline; human approval is pending. |

B1-S1 and B1-S2 remain open.

## B2 disposition

| Finding | Client result and regression evidence |
|---|---|
| A1-06 | Corrected. Rejected date ranges retain both inputs. The regression corrects the dates in place and verifies that dashboard revenue returns. |
| A1-07 | Corrected. Loading, failed and missing catalog entries remain unknown. The regression recovers with a partial catalog and verifies only the resolved code becomes operational. |
| A1-08 | Corrected. A failed directory read shows unavailable and suppresses the pagination total. Retry with a successful empty directory shows zero. |
| A1-09 | Corrected. Failed account saves retain local settings and show a localized retry for each failed field. The regression fails both PATCH requests, retries each and checks both payloads. |

All four regressions are in `super-admin/src/test/adminRecovery.test.tsx`. B1-S1 and B1-S2 remain open.

## B1 disposition

| Finding | Client result | Remaining dependency |
|---|---|---|
| A1-01 | Corrected. Apply verifies the submitted ID against company-filtered creation audit events and checks the returned company, action, subject class and subject ID before POST. Missing evidence fails closed. | **Backend blocker B1-S1.** Platform middleware verifies authentication, active account, platform role and configured MFA. The global apply endpoint accepts only a request ID. The controller loads that row without company scope. The service locks the subscription identified by the request using the tenant global scope, which returns no rows without tenant context. The server needs to bind the expected company, stored request and subscription together under the lock and support a clean platform session. See `backend/routes/api.php:585–586,617`, `SaasPlatformController.php:243–248`, `SubscriptionLifecycleService.php:296,314–318`, `BelongsToCompany.php:18–29`. Authorization verified by source inspection only. |
| A1-02 | Corrected. Invoice detail and the latest-invoice summary display a payment only for an explicit matching invoice ID in the company's billing response. Unlinked attempts remain visible in company billing. | **Backend blocker B1-S2.** The model stores `saas_invoice_id`. The platform response omits it, so live invoice payment references remain unavailable until the backend exposes and documents the association. See `backend/app/Domain/SaaS/Services/BillingService.php:88`, `SaasPlatformController.php:255–268`, `docs/openapi.yaml:8519–8531`. |
| A1-03 | Corrected. Both plan forms and their shared serializer reject fractional, malformed, negative and unsafe integers. Blank limits are omitted and zero is preserved. Enabled trial durations must be positive when supplied. | None identified. |
| A1-04 | Corrected. A synchronous ref guards confirmation, the dialog disables confirmation during submission, and settlement releases the guard for a deliberate retry. | None identified for same-form submission. |
| A1-05 | Corrected. Protected 401/419 responses and logout lock privileged routes and clear query/mutation caches. The lock survives reload. Sign-out failure offers retry, and stale responses cannot restore a previous identity's data. | If the API is unreachable the browser cannot confirm server revocation. The client stays locked. |

B1 tests passed in 9 Vitest files (24 tests). The four medium findings carried forward to B2. The table below preserves the A1 observations and acceptance criteria.

## A1 evidence

| ID | Priority | Finding and evidence | Acceptance check for a fix |
|---|---|---|---|
| A1-01 | High | **Plan change can target a different company from the one on screen.** The detail page accepts a free-form stored request ID, enables Apply for any nonblank value, and confirms without displaying the target company or plan. It sends only that ID to the global apply endpoint and refreshes the displayed company's queries. A valid request for B entered on A's page would ask the API to apply B's request. See `features/subscriptions/SubscriptionDetailPage.tsx:93, 70–75, 244–260, 267–275`, `api/platform.ts:271–272`. | A company-scoped selection or verified request preview binds the request to the displayed company. With a mismatched or unverifiable target, no apply request is sent. |
| A1-02 | High | **Invoice detail attributes an unrelated payment to the invoice.** The screen matches the invoice by ID but always selects the company's first payment, then shows its amount, provider and reference under the invoice. The billing mapper retains no invoice association. The subscription summary similarly pairs first invoice and first payment. See `features/billing/InvoiceDetailPage.tsx:22–24, 61–67`, `api/platform.ts:228–238`, `features/subscriptions/SubscriptionDetailPage.tsx:67–68, 162–175`. | With two invoices and a payment for only one, the other shows no attributed payment. If the API provides no relationship, show company payments separately. |
| A1-03 | High | **Invalid plan limits become different valid wire values.** Limit fields accept text. Plan creation and new versions pass it through integer-prefix parsing. In an offline call to the actual serializer, vehicle limits of `5.9`, `10oops`, and `vehicles` produced JSON values of `5`, `10`, and `null`. Null denotes unlimited under ADR-050. Trial days use the same parser. See `features/plans/VersionForm.tsx:56, 63–72`, `features/plans/entitlements.ts:92–100`, `features/plans/PlanCreatePage.tsx:32`, `features/plans/PlanDetailPage.tsx:62`, `api/client.ts:39`. | Both submit paths reject malformed or unsafe integers before sending. Explicit zero and intentionally blank limits retain their documented meanings. |
| A1-04 | High | **Plan-version confirmation permits repeat writes.** The dialog remains open until the response succeeds, calls the create mutation on each confirmation, and omits its pending prop. The shared confirm button defaults to enabled. Each confirmation can issue another POST for an immutable version while the first is outstanding. See `features/plans/PlanDetailPage.tsx:61–66, 199–210`, `components/ui.tsx:82, 111`, `api/saas.ts:23–27`. | With a delayed response, repeated confirmation sends one version POST. A failed submission allows a deliberate retry. |
| A1-05 | High | **Session expiry and failed sign-out can leave privileged content on screen.** A feature request's 401 becomes a local error. The query defaults suppress retries but do not clear session data, and the guard reads a separate cached query. Logout clears the cache and navigates only after the POST succeeds. Its click handler discards the promise. A rejected logout has no visible feedback and can leave a shared workstation displaying the signed-in view. See `api/client.ts:53–61`, `main.tsx:16–25`, `features/auth/session.tsx:4–9`, `app/RequirePlatform.tsx:7–15`, `components/shell/AppShell.tsx:206–210, 350`. | An expired session on a protected read hides private data promptly. Failed sign-out gives explicit feedback and a retry. A subsequent identity cannot see the previous user's cached rows. |
| A1-06 | Medium | **A rejected dashboard date range removes its own recovery controls.** Each edit changes the query key. Both inputs render only when that query has data, so a failed new range leaves no way to correct it in place. See `features/dashboard/DashboardPage.tsx:93–98, 110–122`. | After a rejected range, both inputs remain editable and the user can restore results without leaving the page. |
| A1-07 | Medium | **Missing feature metadata is labeled operational.** While the catalog loads, fails, or omits an entitlement code, the subscription detail defaults its classification to available and translates that to operational. See `features/subscriptions/SubscriptionDetailPage.tsx:63, 199–203`. | An unresolved code stays unknown until catalog metadata establishes availability. |
| A1-08 | Medium | **Company count can report zero on failure.** The directory defaults an absent total to zero, then renders it when the query leaves loading, including on error. See `features/companies/CompanyListPage.tsx:68, 89`. | A failed read shows unavailable. A successful empty response still shows zero. |
| A1-09 | Medium | **Preference writes can silently fail.** Language and theme update locally before the PATCH. Both handlers discard errors, so a user receives no indication the server still has the old preference. See `components/shell/AppShell.tsx:212–224`. | A failed PATCH distinguishes a local choice from a saved account preference and permits retry. |

No critical defect was established in this client-only batch. No finding asserts a server authorization bypass.
