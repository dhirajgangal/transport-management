# Super Admin backend API plan · C3 preparation

**Status after C3.1 (accepted 28 November 2026):** items 1 (B1-S1), 2 (B1-S2) and 3 (platform roles) are implemented and verified. D1 is answered: support is read-only (ADR-058). The old apply route answers `410 route_replaced`. C3.2 (awaiting approval) implements item 4 with invitations, answering D2 with single-use 72-hour links and mandatory MFA; C3.3 (awaiting approval) adds platform role change and MFA recovery and reset, completing item 4. Items 5–10 and D3–D8 are open. The text below is the plan as written before implementation; its line references and "current" behaviour describe that revision.

28 November 2026 · Plan only. No backend code was changed. Paths start at `backend/` unless stated. Line references are from the current working tree.

These APIs would unblock the Super Admin features still missing after C1 and C2. Each item lists endpoints, permission, validation, reusable code and acceptance tests. Items marked **decision** need the product owner before implementation. All new routes sit in the existing platform group (`routes/api.php:586`: `auth:sanctum`, `account.active`, `platform`, `platform.mfa`), write an audit event, and return amounts as decimal strings.

## Cross-cutting finding: platform roles are not enforced

`EnsurePlatformAdmin` checks only `is_platform_admin`. `PlatformRole` has `super_admin` and `support`, but no route distinguishes them, so a support user can suspend companies, change plans and enable enforcement. Item 3 fixes this, and items 4 onward depend on it.

**Decision D1.** What may `support` do? Proposed default: read everything, write nothing. Every write in this plan is shown as super admin only until D1 is answered.

## Priority order

| # | Item | Why first | Size |
|---|---|---|---|
| 1 | B1-S1 plan-change apply binding | Existing endpoint can act on the wrong company and fails without tenant context | S |
| 2 | B1-S2 invoice–payment association | Existing response hides a stored relationship; no write | XS |
| 3 | Platform role authorization | Prerequisite for safe user/role management and every new write | M |
| 4 | Platform users and sessions | No way to manage platform operators today | M |
| 5 | Plan-change requests and subscription lifecycle | Replaces the free-form request ID; adds trial start, renew, cancel | M |
| 6 | Manual billing payments and invoices | Billing is read-only; live gateway stays off | M |
| 7 | Company edit and directory filters | Edit missing; filters are page-local | S |
| 8 | Audit filters, names and export | Audit has company and action filters only | S |
| 9 | Feature catalog safe update | Found in C3: editing would erase `meta` and reset `sort_order` | XS |
| 10 | Platform reports | No platform report API; report set undefined | L, **decision** |

## 1 · B1-S1 · Bind plan-change apply to company, request and subscription

**Problem.** `POST /platform/saas/plan-change-requests/{changeRequest}/apply` accepts only a global request ID (`SaasPlatformController.php:243–248`). `SubscriptionLifecycleService::applyPlanChange` (`:304`) locks the subscription through the tenant global scope (`BelongsToCompany.php:18–29`), which returns no row without tenant context.

- **Endpoint.** Replace with `POST /platform/saas/companies/{company}/plan-change-requests/{changeRequest}/apply`. Keep the old route returning `410 route_replaced` for one release, or remove it if no client uses it (the Super Admin client is the only caller).
- **Validation.** The request's `company_id` must equal `{company}`, otherwise `404`, without revealing that the ID exists. The status must be pending (`409 plan_change_not_pending`). Lock the request and its subscription with `withoutGlobalScope('company')` plus explicit `company_id` in one transaction. The subscription must be the company's current one (`409 subscription_changed`).
- **Permission.** Super admin.
- **Reuse.** `applyPlanChange` with an explicit-company lookup. `AuditLogger::log('saas.plan_change.applied', …)` with company ID.
- **Tests.** Apply for company A with B's request → 404, no change to either. Clean platform session with no tenant context → success. Request already applied → 409, no second event. Concurrent applies → one success. Support user → 403 once item 3 lands.

## 2 · B1-S2 · Expose the invoice association in billing history

**Problem.** `saas_payment_attempts.saas_invoice_id` is stored (`BillingService.php:88`), but `billingHistory` omits it (`SaasPlatformController.php:255–268`). The client already matches on `saas_invoice_id` and shows unavailable until it is present.

- **Change.** Add `saas_invoice_id` (nullable integer) to each payment row. Update `docs/openapi.yaml` (around line 8519) and regenerate client types.
- **Permission.** Unchanged (read).
- **Tests.** Two invoices with a payment for one: only that invoice's ID appears on the payment. Unlinked attempt → `null`. Another company's payment never appears.

## 3 · Platform role authorization

- **Change.** Add middleware `platform.role:super_admin` (or a policy per action) and apply it to every platform write. Reads stay open to both roles unless D1 says otherwise. Return `403 platform_role_forbidden`.
- **Session payload.** `GET /auth/platform/session` already returns `platform_role`; the client will use it to hide writes, but the server decides.
- **Tests.** Route matrix test: every platform `POST`/`PATCH`/`DELETE` returns 403 for `support` and succeeds for `super_admin`. Reads succeed for both. A demoted user's next request is denied without a new login.

## 4 · Platform users and sessions

| Method and path | Purpose | Validation |
|---|---|---|
| `GET /platform/users` | Paginated platform operators. `search`, `role`, `status` filters | `per_page` ≤ 100 |
| `POST /platform/users` | Create or invite an operator | `name`, unique `email`, optional `mobile`, `platform_role` in enum. **Decision D2:** invitation link or temporary password |
| `PATCH /platform/users/{user}` | Change name, role or status | Cannot demote or disable the last active super admin (`409 last_super_admin`). Cannot change own role |
| `POST /platform/users/{user}/reset-mfa` | Clear `mfa_secret` and `mfa_confirmed_at` | Not for self. Revokes that user's sessions |
| `GET /platform/users/{user}/sessions` | Web sessions and tokens | Return IP, user agent, last activity only. Never the session payload or token |
| `POST /platform/users/{user}/sessions/revoke` | Revoke all sessions and tokens | Revoking own current session logs out |

- **Scope.** Only users with `is_platform_admin = true`. Tenant users are never listed or editable here.
- **Reuse.** `users` columns `is_platform_admin`, `platform_role`, `status`, `mfa_*`, `last_login_at`. The `sessions` table (database driver: `user_id`, `ip_address`, `user_agent`, `last_activity`). Sanctum `personal_access_tokens`. `AuditLogger`. `Password::defaults()` as used in `Platform/CompanyController.php:56`.
- **Permission.** Super admin for every write. Support may read only if D1 allows.
- **Tests.** Last super admin cannot be demoted or disabled, including two concurrent demotions. Tenant user ID → 404. MFA reset forces MFA setup on next login. Revoke ends an open browser session (next request 401) and deletes tokens. Session listing never returns payload. Every write creates an audit event with actor and target.

## 5 · Plan-change requests and subscription lifecycle

| Method and path | Purpose | Reuse |
|---|---|---|
| `GET /platform/saas/companies/{company}/plan-change-requests` | Pending and past requests with from/to plan | `SaasPlanChangeRequest`, explicit company filter |
| `POST /platform/saas/companies/{company}/subscriptions/trial` | Start a trial for a company without a subscription | `startTrial` (`:39`). Repeat trial blocked by B-SaaS-04 |
| `POST /platform/saas/companies/{company}/plan-change-requests` | Create a request on the company's behalf | `requestPlanChange` (`:275`) |
| `POST /platform/saas/subscriptions/{subscription}/renew` | Manual renewal for one period | `renew` (`:254`). Proration blocked by B-SaaS-03 |
| `POST /platform/saas/subscriptions/{subscription}/cancel` | Cancel with reason | `cancel` (`:228`), reason ≤ 500 |

- **Validation.** Every subscription route takes the company from the subscription and checks it is not a different company's ID passed with a mismatched path. Plan and version must be active. Billing interval in the enum. Grace periods (B-SaaS-01), proration (B-SaaS-03), repeat trials (B-SaaS-04) and over-limit downgrades (B-SaaS-05) stay policy-blocked: return `422 policy_pending` instead of choosing a rule.
- **Client effect.** The request list replaces the free-form request ID in subscription detail, which removes the A1-01 client workaround.
- **Tests.** Trial for a company that already has one → 409. Renew a suspended subscription → 409. Cancel records the reason in subscription events. Request list for A never includes B. Each write is one event and is idempotent under a repeated request key (ADR-021).

## 6 · Manual billing payments and invoices

| Method and path | Purpose |
|---|---|
| `POST /platform/saas/subscriptions/{subscription}/invoices` | Issue the invoice for the current period |
| `POST /platform/saas/invoices/{invoice}/payments` | Record a manual payment (bank transfer, UPI, cheque) for verification |
| `POST /platform/saas/payments/{payment}/verify` | Mark verified or rejected with reason |
| `GET /platform/saas/payments?status=pending` | Reconciliation queue across companies |

- **Validation.** Amount is a decimal string with two places, greater than zero, in the invoice currency. It may not exceed the outstanding amount unless overpayment is approved (**decision D3**). The reference is unique per provider and company. Payment date may not be in the future. A verified payment is immutable; corrections use a reversal row.
- **Reuse.** `BillingService::issueInvoiceForSubscription` (`:25`). `SaasPaymentAttempt` with provider `manual`. `activatePaid` (`:198`) after verification. `Money` BCMath helpers. Live gateway and webhooks stay off (B-SaaS-02).
- **Permission.** Super admin records and verifies. **Decision D4:** require a second operator to verify (four-eyes).
- **Tests.** Decimal strings round-trip exactly. Duplicate reference → 409. Overpayment rule per D3. Verifying activates a pending subscription once. Rejected payment changes nothing. A payment cannot attach to another company's invoice. A repeated request key creates one payment.

## 7 · Company edit and directory filters

- **`PATCH /platform/companies/{company}`.** Name ≤ 160, `timezone` valid, `city`, `address` ≤ 500, `contact_name`, `contact_email` email, `contact_mobile` ≤ 20. `code`, `currency`, `status` and `company_id` are not editable here; status keeps its lifecycle routes. Missing fields are left unchanged. Reuse `CompanyResource`, `AuditLogger` with before/after values.
- **`GET /platform/companies` filters.** `search` on name or code (≤ 160), `status` in `CompanyStatus`, sorted by ID descending, `per_page` ≤ 100. The same shape as the subscription directory (`PlatformAnalyticsController.php:52–56`).
- **Decision D5.** Legal name and default locale appear in V2.1 but have no column. Add them or keep them unavailable.
- **Tests.** Partial update leaves other fields unchanged. Invalid timezone → 422. Search matches across pages and the total reflects the filter. Status filter rejects unknown values.

## 8 · Audit filters, names and export

- **`GET /platform/audit-events` additions.** `actor_user_id`, `subject_type`, `subject_id`, `from`/`to` dates in Asia/Kolkata. Use the existing indexes `(company_id, action)` and `(actor_user_id, created_at)`. Add `(created_at)` if range queries need it.
- **Names.** Include `actor_name` and `company_name` resolved server-side. A deleted actor shows `null`, not an error.
- **Export.** `POST /platform/audit-exports` producing redacted CSV, reusing `ReportExportService` (`app/Domain/Accounting/Services/Reporting/ReportExportService.php`) and `SensitiveValueRedactor`. Never include `ip_address` or `user_agent` unless **decision D6** allows.
- **Tests.** Each filter alone and combined. `from` after `to` → 422. Date boundary in IST. Export contains no token, password or session value. Exporting is itself audited.

## 9 · Feature catalog safe update

**Problem (found in C3).** `FeatureCatalogService::upsert` writes `sort_order = data ?? 100` and `meta = data ?? null`, but `GET /platform/saas/features` returns neither field. Any client edit would reset ordering and erase metadata, so the Super Admin does not offer catalog editing.

- **Change.** Either return `sort_order` and `meta` from the list, or add `PATCH /platform/saas/features/{code}` that updates only supplied fields. Keep the planned-availability lock (`assertCatalogAvailabilityLocked`).
- **Decision D7.** May operators create new feature codes, or only edit existing ones? A new code has no product behind it until engineering ships one.
- **Tests.** Editing the name keeps `sort_order` and `meta`. A planned feature cannot become available. Unknown code on PATCH → 404.

## 10 · Platform reports

No platform report or export API exists. Tenant reports (`Phase4FReportController`, `ReportExportService`) are company-scoped and must not be reused across tenants.

- **Decision D8.** Which reports does the platform need? Candidates from V2.1: company growth, subscription lifecycle, contracted MRR history, expirations, usage against limits. Each must be an aggregate. No tenant financial or operational records, per AGENTS.md.
- **Shape once decided.** `GET /platform/reports/{report}` with date range, and `POST /platform/report-exports` for CSV/XLSX, reusing `ReportExportService` storage and download signing.
- **Tests.** No tenant ledger, trip or party data in any output. Date range in IST. Export download requires the requesting platform user.

## Decisions needed

| ID | Question |
|---|---|
| D1 | What may the `support` role do? |
| D2 | New platform users: invitation link or temporary password? |
| D3 | Allow manual overpayments? |
| D4 | Require a second operator to verify manual payments? |
| D5 | Add legal name and default locale to companies? |
| D6 | May audit export include IP address and user agent? |
| D7 | May operators create feature codes, or only edit existing ones? |
| D8 | Which platform reports are required? |

Existing SaaS policy blockers B-SaaS-01 to B-SaaS-05 stay open and are not resolved by this plan.
