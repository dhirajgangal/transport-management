# Super Admin handoff · C3 preparation approval gate

**C3 preparation · 28 November 2026.** C2 was accepted for progression. C3 produced the backend API plan, completed the remaining API-ready client fixes, and checked the screens changed in C1–C3 across themes, widths and languages. No backend, mobile, shared-contract or README file changed. Approved baselines are untouched, and the company-detail baseline approval is still pending.

**Backend API plan.** [BACKEND_API_PLAN.md](admin-audit/BACKEND_API_PLAN.md) covers B1-S1, B1-S2, platform roles, platform users and sessions, subscriptions, billing, companies, audit filters, the feature catalog and reports. Each item has endpoints, permissions, validation, reusable services and acceptance tests, in priority order. Two findings came out of the source review:

- **Platform roles are not enforced.** `EnsurePlatformAdmin` checks only `is_platform_admin`, so the `support` role can perform every platform write, including suspensions and plan changes. Role authorization is the plan's item 3 and a prerequisite for user management.
- **Feature catalog editing is not safe.** The API is wired on the server but would reset `sort_order` and erase `meta` on every edit, because the list response omits both. The client keeps the catalog read-only.

The plan lists eight owner decisions (D1–D8), starting with what `support` may do.

**Client fixes.** No new API-ready workflow remained after C1 and C2, so C3 fixed defects found during the check:

- **Billing statuses translated.** Invoice and payment statuses were shown as raw server codes such as `paid` in every language. The billing list, its filters and invoice detail now translate the stored values (invoice draft, issued, paid, void, failed; payment pending, verified, failed, rejected). An unrecognised code still shows as sent.
- **Phone dialog margin.** The company lifecycle dialog ran edge to edge on a phone. It now keeps a margin.

**Screen check.** VS Code's internal browser could not be controlled from this session, so the check used installed Chrome, headless, against a production build in a temporary directory with intercepted API responses. Eight screens and states were captured: dashboard, company detail, the rejected reactivation dialog, the suspend dialog, subscription detail with an invalid extension, filtered billing, the audit log and audit event detail. They covered six runs: EN light and dark at 1440×900, EN light at 768×1024, EN dark at 390×844, HI light at 1440 and GU dark at 1440. That makes 48 screenshots in [evidence/c3](admin-audit/evidence/c3/), named `<screen>-<locale>-<theme>-<width>.png`. Every interaction ran: the dialogs opened, the server's rejection displayed, the filters applied and the invalid input was flagged. No run had a page error or horizontal page overflow. At 390 px the audit and billing tables scroll inside their cards.

**Compared with V2.1.** Company detail, the reactivate confirmation and SaaS invoices match V2.1 in structure. Known differences come from the API or earlier decisions, so they were not changed:
- V2.1 invoices are a platform-wide index with a Company column and Create invoice. The API has per-company billing only.
- Amounts show the server decimal string (`INR 2499.00`) instead of `₹2,499`.
- Billing sits under the Subscriptions route, so the sidebar highlights Subscriptions. Navigation was kept.
- The V2.1 reactivate dialog has a required reason that the API does not accept.
- Dates in Hindi keep a Latin `am`/`pm` from the browser's formatter.

**Verification from `super-admin/`, Node v25.4.0.** Both TypeScript projects passed using temporary build metadata. `npm run lint` passed with zero ESLint diagnostics. `npm test` passed **38 tests in 12 files**. The billing regression now also checks a translated status option and an untranslated fallback. Playwright specs were not run. Port 3306, port 8001 and the database were not accessed. No dependency was added.

**Blocked.** Everything in the backend plan, including B1-S1 and B1-S2. Platform users, roles and reports remain deferred panels. The Hindi and Gujarati status names need human review.

## C2 record

**C2 · 28 November 2026.** B2 and C1 were accepted for progression, not for final release. C2 completed two workflows that existing APIs support: the dashboard reporting context and audit-log company attribution. Platform users, roles and reports have no platform API and stay blocked. Navigation is unchanged. The company-detail baseline approval from C1 is still pending.

- **Dashboard.** After the dashboard loads, the filter row shows the period the server applied, including its default range when no dates are chosen, with the timezone. Before this, the growth chart and counts gave no indication of their range. The gateway sentence and a new automatic-renewal-charges sentence now come from the response's `runtime` settings. Before this, the gateway sentence was fixed text that said "off" whatever the server reported. Until the dashboard loads, the original sentence stays, so the approved `SA-DASH` light baseline, which does not mock the dashboard API, is unaffected. Calendar dates use a new date-only formatter that rejects impossible dates and does not shift the day. A response without `runtime` or `period` no longer breaks the page.
- **Audit log.** The list and event detail now show which company each event belongs to. The API returned `company_id`, but no screen displayed it. A company event links to the company page. An event without a company reads Platform instead of looking like missing data. Only the ID is shown, because the audit API returns no company name. The company filter accepts only a positive whole number. Before this, the server cast text such as `abc` to 0 and returned an empty list with no explanation.

**Verification from `super-admin/`, Node v25.4.0.** Both TypeScript projects passed using temporary build metadata. `npm run lint` passed with zero ESLint diagnostics. `npm test` passed **38 tests in 12 files**, including four in the new `src/test/dashboardAuditWorkflows.test.tsx`. During development, the B2 dashboard regression caught the crash on a partial response; it passes unchanged. A production build in a temporary directory was opened in installed Chrome at 1440×900 with intercepted requests. The loaded dashboard and the audit list with a rejected filter were captured in light and dark. Hindi and Gujarati strings were added but not captured. Port 3306, port 8001 and the database were not accessed. Playwright specs were not run. No dependency was added.

**Blocked.** Platform users, invitations, roles and sessions, and platform reports and exports, have no platform API. Their sidebar entries keep the existing deferred panels. The audit log also has no date-range or actor filter and no export, and actors appear as IDs only. Backend blockers B1-S1 and B1-S2 and the missing company, subscription and billing APIs from C1 remain open.

## C1 record

**C1 · 28 November 2026.** Company lifecycle, subscription actions and company billing are complete for the APIs that exist. B1 was accepted earlier. B2 was at its approval gate with its recorded evidence (28 tests in 10 files); C1 started on the owner's instruction, and no separate B2 acceptance is recorded. Six findings were corrected. [C1 disposition](admin-audit/ADMIN_ISSUE_REGISTER.md)

- **Company lifecycle.** Activate and reactivate now ask for confirmation by company name. Before this, they posted on the first click. All three actions show the server's error inside the dialog and keep it open for a retry. A synchronous guard sends one request per confirmation. The suspend reason is trimmed, optional and limited to the server's 500 characters.
- **Service and access.** The row is labelled Subscription, as in V2.1. It shows the plan and subscription status and links to the subscription page. The data-scope row now has its own label instead of repeating the value.
- **Subscription actions.** Trial extension accepts only whole days from 1 to 365, the server's range, and shows a localized message otherwise. Before this, `7.5` was sent as 7.5 and text as `null`. Enable enforcement is disabled once enforcement is on, and the state reads On or Off instead of `true` or `false`. A double confirmation no longer counts the blocked click as success, which used to close the dialog early.
- **Company billing.** Invoice-number search and invoice and payment status filters now work. They filter the records the server returned, which is at most 100 of each, and a note says so at that limit. A successful empty history says "No invoices" or "No payment attempts" instead of Unavailable. A filter with no results says so.

**Verification from `super-admin/`, Node v25.4.0.** Both TypeScript projects passed using temporary build metadata. `npm run lint` passed with zero ESLint diagnostics. `npm test` passed **34 tests in 11 files**, including six in the new `src/test/companyBillingWorkflows.test.tsx`. They cover rejected and repeated reactivation, the reason limit and trimming, the subscription link, billing filters and empty states, trial-day validation with enforcement, and the subscription double confirmation. A production build in a temporary directory was opened in installed Chrome at 1440×900 with intercepted requests. Company detail, the rejected reactivation dialog, filtered billing and the invalid trial extension were captured in light and dark. Company detail and the dialog were also captured in Gujarati. Hindi strings were added but not captured. Port 3306, port 8001 and the database were not accessed. Playwright specs were not run.

**Needs human approval.** Company detail has an approved light baseline (`company-detail-light-win32.png`). The Subscription and Data scope labels follow V2.1 but change that page, so a new baseline needs approval in `docs/ui-baseline-manifest.json`. No baseline or V2.1 PNG was written. `docs/UI_DESIGN_FIDELITY_AUDIT.md` was not updated, because it is shared and outside this batch's scope.

**Still open.** Backend blockers B1-S1 and B1-S2. The following need APIs that do not exist: company editing, subscription creation and renewal, manual payment recording and reconciliation, tenant overrides, and server-side company search and status filters. They remain unavailable.

## B2 record

All four A1 medium findings are corrected in the Super Admin client. The dashboard date filters stay editable after a rejected range. Subscription detail labels unresolved catalog entries unknown. The company directory shows unavailable on failure and zero for a successful empty response. Failed theme and language saves keep the device choices, identify the unsaved account preference and offer separate retries.

**Verification from `super-admin/`.** TypeScript passed for `tsconfig.app.json` and `tsconfig.node.json` using temporary build metadata. `npm run lint` passed with zero ESLint diagnostics. `npm test` passed **28 tests in 10 files**, including four new mocked screen regressions in `src/test/adminRecovery.test.tsx`. Light and dark failure states were compared with V2.1 references using a local production build and intercepted requests.

**B1-S1 and B1-S2 remain open** for server-side company binding and the invoice association in billing history. B2 stopped at the approval gate. [Issue register](admin-audit/ADMIN_ISSUE_REGISTER.md)

## Accepted B1 record

2026-11-28. All five A1 high findings have client corrections and focused regression coverage. B1 was accepted for progression to B2.

- **Plan changes.** The client checks creation audit evidence from the selected company before POST. The two-company regression rejects a foreign row even when the filtered API returns it. The apply endpoint still lacks an expected-company check. Its subscription lookup also depends on tenant context, which a platform session may lack.
- **Invoice payments.** Both invoice views use an explicit invoice association. Current platform billing responses omit the stored invoice ID, so payment references display as unavailable and attempts remain in company billing.
- **Plan editing.** Both submit paths validate whole-number limits before serialization. An immediate confirmation guard prevents duplicate immutable-version requests and permits retry after rejection.
- **Session handling.** Expiry and sign-out clear the query and mutation caches and hide protected content. A failed or unconfirmed logout keeps the local lock across reload and offers a server retry. A stale response from the previous session is discarded.

## B1 verification

From `super-admin/`, both TypeScript projects passed with `./node_modules/.bin/tsc -p <config> --tsBuildInfoFile <temporary-file> --pretty false` (plus `--incremental` for the app). `npm run lint` passed with zero ESLint diagnostics. `npm test` passed **24 tests in 9 files**. Tests used mocked transport. Billing coverage includes unrelated, unlinked and positively matched attempts. Session coverage includes 401, 419, failed logout, retry, and an identity change with an outstanding read.

The production bundle was also rendered in headless Chrome at 1440×900 with mocked responses. Light and dark captures covered login, plan create/detail, subscription detail and invoice detail. No baseline was written. Neither restricted port was accessed. Backend authorization and billing serialization were checked by reading source.

**Next approval decision.** Assign server-side company binding for plan changes and the invoice association in billing history to the backend owner. The issue register records both blockers with source evidence. [B1 disposition](admin-audit/ADMIN_ISSUE_REGISTER.md)

## Accepted A1 record

2026-11-28 · A1 was accepted for correction B1. The batch produced a source-level implementation matrix and nine open findings. Five are high, four medium. No critical issue was established.

The first approval decision concerns wrong-target SaaS writes. The plan-change screen accepts a global request ID without verifying its company. Other high findings concern invoice/payment attribution, invalid plan limits, repeated plan-version submissions and session expiry/sign-out. Evidence and acceptance checks are in the [issue register](admin-audit/ADMIN_ISSUE_REGISTER.md). Module coverage, permissions, API wiring and deliberate placeholders are in the [implementation matrix](admin-audit/ADMIN_IMPLEMENTATION_MATRIX.md).

## Fresh verification

Commands ran from `super-admin/` using existing dependencies and Node v25.4.0. TypeScript build metadata went to a temporary directory to preserve tracked build files.

| Check | Command | Result |
|---|---|---|
| TypeScript, app | `d=$(mktemp -d)` then `./node_modules/.bin/tsc -p tsconfig.app.json --incremental --tsBuildInfoFile "$d/app" --pretty false` | Exit 0 |
| TypeScript, tooling | `./node_modules/.bin/tsc -p tsconfig.node.json --tsBuildInfoFile "$d/node" --pretty false` | Exit 0 |
| ESLint | `npm run lint` | Exit 0, zero ESLint diagnostics |
| Existing Vitest | `npm test` | Exit 0, 6 files and 15 tests passed |
| Plan payload spot check | Imported `emptyVersionDraft` and `versionPayload` in Node, then JSON-serialized three invalid vehicle limits | Confirmed A1-03 offline |

Vitest covers API error parsing, decimal formatting/display, plan entitlements, feature matrix and subscription helper logic. It does not exercise the five high findings end to end. npm emitted a user-config warning for `python` on the npm commands.

## Dependencies and next task

The requested `docs/TRANSPORTPRO_MASTER_HANDOFF.md` was absent. A1 used the available Codex handoff, API progress, decisions, blockers, admin architecture, screen map and inventories. Live backend permissions, response shapes, browser behavior and visual fidelity remain unverified in this batch. The eleven signed-in baseline candidates still require separate human review. All checks ran offline with respect to the API and database. A1 changed only the three audit documents.
