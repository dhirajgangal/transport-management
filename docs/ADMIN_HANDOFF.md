# Super Admin handoff · C3.3 approval gate

## UI correction batch · 2 December 2026

Company edit uses the two-column identity card and a read-only lifecycle card. Invoice detail, roles, invite, and sessions keep the shared compact forms and tables. Billing statuses, including succeeded, are translated in English, Hindi, and Gujarati. Export controls that have no API are labeled unavailable. The header search label was removed because there is no platform search API. Approved snapshot files were not overwritten. No development company, invoice, invitation, or session was changed.

Still blocked for release: real email delivery, the unverified development-database incident, external notifications, tenant financial support access, sync and service health, fleet analytics, system monitoring, FASTag, and GPS. The 14 approved light baselines still show the old header search and export buttons.

## MFA setup fix · 29 November 2026 · awaiting approval

**Cause.** `POST /api/v1/auth/platform/mfa/setup` returned HTTP 500 on the developer API: `SQLSTATE[42S22]` unknown column `mfa_pending_secret`. The development database does not have migration `2026_11_28_200000_c33_platform_mfa_recovery`. `backend/storage/logs/laravel.log` shows seven such failures for user 1 between 23:43 and 23:59 IST on 28 November. The write is reached only for a signed-in account without confirmed MFA. The client showed the generic "Request failed".

**Fix.** A missing table or column now answers `503 database_not_migrated` with no SQL, and such query logs keep only the driver reason. Setup discards any earlier unconfirmed secret. The setup screen shows a QR code drawn in the browser (`src/lib/qr.ts`, no new dependency), the manual key with a copy button and a six-digit field; request errors are explained; `/mfa` redirects when signed out or already verified.

**Verification**, isolated (33417, 8047, 4187): on a database without the migration the failure was reproduced (8 of 8); after migrating, the full setup, sign-in, recovery, rotation and rate-limit flow passed (36 of 36). The QR on screen and 19 generated sizes decoded exactly with the macOS decoder. Backend: 5 files, 35 tests, 510 assertions, plus the contract test; PHPStan and Pint passed. Client: 52 tests, TypeScript, ESLint. [Evidence](admin-audit/evidence/mfa-fix/)

**Follow-up, 29 November.** The owner reports all migrations applied (`Nothing to migrate`). The web API resolves to `127.0.0.1:3306/transportpro` with no cached configuration or database override. The newest `mfa_pending_secret` failure in the log is at 00:01:45 IST and nothing was logged afterwards, so no failure after migration is on record. Query failure logs now include the database host, port and name. The schema was not read; confirm with a retry, or this read-only command from `backend/`:

```bash
php artisan tinker --execute 'echo DB::connection()->getConfig("host"), ":", DB::connection()->getConfig("port"), "/", DB::connection()->getDatabaseName(), " column=", var_export(Schema::hasColumn("users", "mfa_pending_secret"), true), " codes=", var_export(Schema::hasTable("platform_recovery_codes"), true), " invitations=", var_export(Schema::hasTable("platform_invitations"), true), PHP_EOL;'
```

**Owner actions, not performed.** Port 3306 was not accessed. Item 1 is reported done by the owner.

1. Decide whether to migrate the development database, whose integrity is [unverified](admin-audit/DATABASE_INCIDENT.md). Back it up first, review with `php artisan migrate:status` and `php artisan migrate --pretend`, then run `php artisan migrate`.
2. Treat the exposed setup key as compromised: delete that entry from the authenticator app, sign in, choose Set up authenticator and confirm the new key. This discards the old secret. If the account asks for a code instead, use Profile, Replace authenticator.

**C3.3 · 28 November 2026 · awaiting approval. Nothing is committed.** C3.2 and contract 0.21.0 were accepted for progression, not release. C3.3 adds role changes, MFA recovery and a platform password rule, with contract **0.22.0** (needs approval). All three reachable peer sessions confirmed they would not edit these paths during the batch.

## What changed

- **Roles (ADR-061).** Change another operator between super admin and support; a read-only roles and permissions screen. Support stays read-only. Own role is protected, and so is the last active super admin, including simultaneous changes.
- **Recovery codes (ADR-062).** Ten single-use codes at authenticator setup, shown once; sign in with one; regenerate with password and authenticator code. Replacing an authenticator keeps the old one until the new one is confirmed.
- **MFA reset (ADR-062).** Another super admin, with their own password and code; all the target's sessions end.
- **Passwords (ADR-063, owner decision).** Twelve characters for platform accounts only. A platform password change needs verified MFA and ends other sessions.

## Verification

Isolated API 8047, web 4187 and disposable MySQL on 33417, each process limited to one loopback port; the API reported the disposable database before other requests. Ports 3306, 8000 and 8001 were not accessed. VS Code's internal browser could not be controlled from this session, so installed Chrome ran headless.

| Check | Result |
|---|---|
| Live browser, [results](admin-audit/evidence/c3-3/results.json) | 61 of 61: role change and protections, 11-character refusal, codes shown once, use and reuse, regeneration, replacement, password change, reset, audit entries, EN/HI/GU, 390 px |
| Two processes, [log](admin-audit/evidence/c3-3/race.log), 40 pairs | Crossed demotions, demotion against deactivation, crossed MFA resets: one side refused each time and an enrolled super admin remained. The same recovery code used twice: one accepted |
| Backend | 14 files, 79 tests, 898 assertions; new `PlatformRecoveryAndRolesTest` 9 tests, 153; PHPStan zero errors; Pint passed |
| Client | TypeScript, ESLint, 50 tests in 14 files; types generated from the contract; mobile TypeScript passed |

After the live run, one audit entry for a wrong authenticator code was added; it is covered by the backend test, not by the browser run. One earlier browser run stopped at a script timing fault. The full backend suite and Playwright specs were not run. The recovery-code capture shows codes of a disposable account.

## Design comparison

Roles and permissions matches V2.1 structure; roles are the two that exist. Profile keeps the approved layout and gains the security actions. [Differences](UI_DESIGN_FIDELITY_AUDIT.md#super-admin-c33--28-november-2026). No baseline or V2.1 PNG was written. **The profile screen and the platform users header changed**, so the approved profile light baseline needs new human approval, in addition to the sidebar change from C3.2.

## Release

- Backend and Super Admin together, with migrations `2026_11_28_180000_c32_platform_invitations` and `2026_11_28_200000_c33_platform_mfa_recovery`, plus the transfer changes noted below for `1e92410`.
- Existing platform users have no recovery codes until they generate them. Keep at least two enrolled super admins and have each generate codes.

## Open

- **Real email: not ready** (C32-B2). Only test delivery was exercised. `backend/.env` was edited outside this session at 23:50:17 IST and now sets `MAIL_MAILER=smtp`; that configuration was not read beyond the mailer name, or tested. No verification run could send mail.
- **Database incident: open**, integrity unverified. [Record](admin-audit/DATABASE_INCIDENT.md). Do not sign in through the developer servers on 8000 and 5173: they serve this working tree and the development database, which has neither new table.
- C33-01 to C33-03, C32-02 to C32-04 and C31-02 to C31-05 in the [register](admin-audit/ADMIN_ISSUE_REGISTER.md); screenshot approvals; contract 0.22.0.

## C3.2 record

**C3.2 · accepted for progression, not release.**

### What changed

- **Platform users.** List with search, role and status; deactivate and activate. Super admin only, reads included. Own account and the last active super admin are protected.
- **Invitations.** Single use, 72 hours, only the token hash stored, resend and withdraw. No temporary password (ADR-059).
- **Sessions.** Active web sessions with device, MFA state and a hashed reference; revoke one or all.
- **MFA (owner decision: all platform users).** Mandatory and bound to the browser session (ADR-060). This also closes two weaknesses in the earlier code: one verified device opened other password-only sessions, and a password-only session could replace the authenticator.
- **C31-01 fixed.** The header shows the signed-in platform role.

### Verification

Isolated API 8047, web 4187 and a new disposable MySQL on 33417, each process limited to one loopback port. The API reported port 33417, the disposable database and data directory before other requests. Ports 3306, 8000 and 8001 were not accessed.

| Check | Result |
|---|---|
| Live browser, [results](admin-audit/evidence/c3-2/results.json), installed Chrome, headless | 64 of 64: invite, accept once, forced MFA setup, support refusals, session binding, revoke one and own, deactivate and activate, resend and withdraw, legacy account, EN/HI/GU, 390 px |
| Two processes, [log](admin-audit/evidence/c3-2/race.log), 20 rounds | Each round: one acceptance and one account; of two super admins deactivating each other, one refused and one stayed active |
| Backend | 11 files, 65 tests, 717 assertions passed, including the new `PlatformUsersTest` (9, 141) and the platform, sign-in, subscription, GPS and contract files; PHPStan zero errors; Pint passed |
| Client | TypeScript, ESLint, 46 tests in 13 files; generated types updated; mobile TypeScript passed |

An earlier browser run had 3 failures from reading screens before they loaded; it also showed the Set up button flashing for enrolled accounts, which is fixed. The full backend suite and Playwright specs were not run.

### Design comparison

Platform users, invite and sessions were compared with V2.1 in light and dark; MFA in light. All are partial. [Differences](UI_DESIGN_FIDELITY_AUDIT.md#super-admin-c32--28-november-2026). No baseline or V2.1 PNG was written. **The sidebar changed:** Users & roles no longer says "Later phase", so the approved light baselines that show the sidebar need a new human approval.

### Real email readiness

Only test delivery was exercised (`log` mailer in isolation, fake mailer in tests). `.env.example` has `MAIL_MAILER=log` and a `.local` sender. Before release: choose a provider and sender domain, set `MAIL_*` and a public `SUPER_ADMIN_URL`, and verify delivery to a real inbox. Outside local and testing, invitations are refused with a test mailer or a local link address.

### Release

- Backend and Super Admin together, with migration `2026_11_28_180000_c32_platform_invitations`.
- Every signed-in platform user must verify MFA again; accounts without it must set it up. Keep at least two enrolled super admins: there is no reset (C32-B1).
- The release also carries the account-transfer changes noted for `1e92410` below.

### Developer servers

The API on port 8000 and Vite on 5173 serve this working tree and the development database, which is unverified and does not have the new table. Signing in there would write an MFA secret into it. Neither was used or stopped.

### Open at C3.2

C32-01 to C32-04 and C31-02 to C31-05 in the [register](admin-audit/ADMIN_ISSUE_REGISTER.md); blockers C32-B1 and C32-B2; the [database incident](admin-audit/DATABASE_INCIDENT.md); screenshot approvals; contract 0.21.0.

## C3.1 record

**C3.1 · 28 November 2026 · implementation and live verification accepted.** OpenAPI **0.20.0 is approved**, with a coordinated backend and Super Admin rollout. Nothing has been released, and the local Git references show nothing pushed. C3.1 enforces platform roles and closes B1-S1 and B1-S2.

**Database incident, open.** From 22:33:44 to 22:34:11 IST a C3.1 `artisan serve` on port 8410 was connected to `transportpro` on 3306. Business-data integrity remains unverified. Do not access or clean the development database. [Record](admin-audit/DATABASE_INCIDENT.md)

## C3.2 entry conditions

Met on 28 November before implementation: the owner confirmed commit `1e92410` as theirs and approved the baseline, both peer sessions confirmed backend access, and D2 was answered.

## Rollout

- Release the backend and the Super Admin together. The old apply route answers `410`, and support writes are refused.
- Release from a state that contains contract 0.20.0. Commit `1e92410` alone says 0.19.5.
- A backend built from `1e92410` also ships the account-transfer changes: migration `2026_11_28_120000_a2_transfer_client_uuid` and a required `client_uuid`. [CODEX_HANDOFF](CODEX_HANDOFF.md) orders migration and backend before mobile, and app builds from before `1225c50` may be rejected. That work was recorded as awaiting review, so the owner must approve releasing it or separate it first.

## Commit `1e92410`

Inspected read-only. Not reverted, not pushed, not amended.

| | |
|---|---|
| Identity | Author and committer `Dhiren`, 28 November 2026 22:46:53 IST, unsigned, parent `1225c50` |
| Position | Local `main`, one commit ahead of the local `origin/main` reference (not fetched) |
| Size | 148 files, 7,089 insertions, 365 deletions; 84 added, 64 modified; no deletions, renames or mode changes |
| Contents | Super Admin B1–C3.1 47 files; account transfer and mobile 32; shared wiring, contract and documents 13; C3 screenshots 48 (8.4 MB); isolation scripts 7; `README.md` 1 |
| Not found | Environment files, lockfiles, package manifests, build output, caches, debug statements, whitespace errors, baselines or design kits. The only secret-pattern matches are a test password literal in `PlatformRoleAndBindingTest` |

**Unexpected:**

1. The message describes translations, a date formatter, a query-client refactor and tests. It does not mention platform role enforcement, the replaced apply route, the transfer migration or the breaking `client_uuid` requirement.
2. It combines accepted C3.1 with the account-transfer work, whose own session reported it as awaiting commit approval. That session reports all 43 of its files are included: 40 identical to its verified copies and 3 differing by C3.1 changes.
3. It includes a `README.md` rewrite (168 insertions, 43 deletions) that was already uncommitted before final verification and belongs to neither batch's file list.
4. The isolation guard is only partly committed. `run.sh` lacks the `test` step, and `README.md`, `browser.mjs` and `phpunit-bootstrap.php` in `scripts/c3-1-isolation/` are uncommitted. Keep them.

**Ownership:** the owner confirmed on 28 November that the commit is theirs, after this inspection. Neither session made it.

## Still open

- Findings C31-01 to C31-05. [Register](admin-audit/ADMIN_ISSUE_REGISTER.md)
- Screenshot approvals: C3.1 captures, the company-detail baseline from C1, and the earlier unapproved candidates. No baseline or V2.1 PNG was written.
- The database incident.

## What changed in C3.1

- **Platform roles (owner decision D1, ADR-058).** Every `/platform` route checks the role. `super_admin` reads and writes. `support` only reads and gets `403 platform_role_forbidden` on writes. The client disables write controls for support and says why.
- **B1-S1.** Plan changes apply through `/platform/saas/companies/{company}/plan-change-requests/{changeRequest}/apply`, bound to the company and its current subscription. The old global route answers `410 route_replaced`. The client's audit-event cross-check is gone.
- **B1-S2.** Billing history returns `saas_invoice_id`. Company billing shows each payment's invoice; invoice detail shows only its own payment.
- **Contract.** `docs/openapi.yaml` is 0.20.0, with two breaking changes. No migration.

## Live verification

Isolated PHP server on 127.0.0.1:8047, web build on 127.0.0.1:4187, disposable MySQL 9.7.4 on 33417. Each process could open outbound connections to one loopback port only; the block was proven with a canary port. Before any other request the API reported `127.0.0.1:33417`, database `transportpro_c31_verify3`, and the disposable data directory. [Guard and commands](../scripts/c3-1-isolation/README.md)

| Check | Result |
|---|---|
| Support permissions, [results](admin-audit/evidence/c3-1/results-support.json) | 70 of 70. Controls disabled on companies, company create and detail, plans, plan create and detail, and subscription detail; billing and invoices readable; the UI sent no platform write; all 14 platform write routes answered 403; database snapshot identical before and after |
| B1-S1, B1-S2, [results](admin-audit/evidence/c3-1/results-binding.json) | 49 of 49. Another company's request: 404, same body as a missing ID. Superseded subscription: 409. Malformed ID: not sent. Old route: 410. Own request: applied once, then 422. Only company A's subscription changed. Linked, unlinked and foreign payments shown correctly |
| Backend, targeted | `PlatformRoleAndBindingTest` 8 tests, 89 assertions; `Phase6SubscriptionTest` 14, 84; `OpenApiRouteCoverageTest` 2, 11. All passed on the disposable server |
| Client, targeted | Both TypeScript projects and ESLint passed; 13 tests in `platformOwnership`, `companyBillingWorkflows` and `PlanDetailPage` passed (Node v26.13.1) |
| Contract | Types generated from `openapi.yaml` are identical to `packages/api-contract/schema.ts` |

**Not covered live:** the company Activate and Reactivate buttons (all fixture companies were active; the server refusal of both routes was checked), a platform account without a role (backend test only), MFA-enabled operators, and Hindi or Gujarati beyond the read-only notice on company detail. The targeted backend run verified the runner's database settings and the server identity before PHPUnit started.

An earlier run failed one check because `index.html` requests Google Fonts, which the guard blocked (C31-02). The check now names that request. Screenshot capture was corrected twice to include content below the fold; the recorded results are from the last run on a fresh database. Full test suites and Playwright specs were not run.

## Design comparison

Light and dark captures at 1440×900 were compared with the V2.1 companies, create company, company detail, plans, plan editor, subscription detail, invoices and invoice detail references. Structure matches or follows earlier approved differences; no reference row is PASS. [Comparison](UI_DESIGN_FIDELITY_AUDIT.md#super-admin-c31--28-november-2026) · [Captures](admin-audit/evidence/c3-1/)

## Open findings

C31-01 (medium) the header calls a support user "Super Admin". C31-02 to C31-05 are low. None was fixed in this pass. [Register](admin-audit/ADMIN_ISSUE_REGISTER.md)

## C3 record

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
