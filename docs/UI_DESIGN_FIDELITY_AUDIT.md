# UI design fidelity audit — Phase 8A.2

Phase 8A.1 visual approval failed. This pass rebuilds page structure against `TransportPro_Super_Admin_UI_V2_1/screens/`. Comparison with those original PNGs stays PARTIAL where intentional differences are documented. No original-reference row is marked PASS.

Phase 8A.2 is complete for continued development. The human approved the 14 light-theme 1440×900 screenshots on 2026-11-26, and those Playwright baselines pass with `updateSnapshots` set to `none`. Dark and responsive screenshots are not baselines.

Evidence directory: `super-admin/e2e/screenshots/phase-8a-2/`.

Mocked shots come from `e2e/phase-8a-2-visual.spec.ts` at 1440×900 with synthetic fixtures. Live shots (`live-*.png`) are the development API on `http://localhost:5173` after an existing platform session. Reference PNGs are 2880×1800 (1440×900 at 2×). Comparisons place the PNG beside the implementation. They are not a similarity score.

## Totals

| | Count |
|--|--|
| Screens audited | 16 |
| Structure corrected | 13 |
| Visual status PASS | 0 |
| PARTIAL | 13 |
| FAIL | 0 |
| REFERENCE_MISSING | 3 |

PARTIAL means the section hierarchy is in place and the remaining differences are listed. A human still has to approve the images. No screen is PASS.

## Requirement verdicts — 2026-11-26 evidence

These verdicts are for the named corrections. They are not visual approval.

| Requirement | Verdict | Evidence |
|--|--|--|
| Company Create two-column form | IMPLEMENTED | `company-create-light.png`, `company-create-dark.png`, `company-create-390.png`, `company-create-768.png`, `company-create-1024.png`, `company-create-1440.png`. Two columns with compact field grids. Legal name, locale, plan, and renewal stay unavailable. Password remains because the API requires it. The action is Save. |
| Company Detail KPI cards and sections | IMPLEMENTED | `company-detail-light.png`, `company-detail-dark.png`, `company-suspend-light.png`, `company-suspend-dark.png`. Four cards, profile, and service/access. The suspend confirmation was captured in both themes. |
| Plan Create pricing, trial, limits | IMPLEMENTED | `plan-create-light.png`, `plan-create-dark.png`, `plan-create-pricing-light.png`, `plan-create-features-light.png`. Tabs keep pricing, trial, limits, and entitlements without one long stack. Typed prices stay when the tab changes. |
| Plan Detail grouped entitlements and history | IMPLEMENTED | `plan-detail-light.png`, `plan-detail-pricing-light.png`, `plan-detail-features-light.png`, `plan-detail-history-light.png`, `plan-detail-dark.png`. Overview, pricing, features, history, and preview are separate tabs. History stays read-only. Save details and Save new version remain separate actions. |
| Feature matrix | PARTIAL | `features-light.png`, `features-dark.png`, both comparison images. Columns are real plans. Planned and synthetic rows say they are not a customer benefit. The page title remains Feature catalog. |
| MFA split layout | IMPLEMENTED | `mfa-light.png`, `mfa-dark.png`, both comparison images. Blue branding panel and highway-truck illustration. Enrollment and verification code flow remain. |
| Profile and security sections | PARTIAL | `profile-light.png`, `profile-dark.png`, both comparison images. Personal information and Security are separate. Password change and session management are unavailable. The reference form inputs are not editable fields. |
| Access denied | IMPLEMENTED | `access-denied-light.png`, `access-denied-dark.png`, both comparison images. Centered card, no platform navigation. Heading remains "You do not have platform access." |
| Dashboard unavailable states | IMPLEMENTED | `dashboard-light.png`, `dashboard-dark.png`, `dashboard-390.png`, `dashboard-768.png`, `dashboard-1024.png`, `dashboard-1440.png`. Four KPI cards. The growth chart has no axis scale and no month labels. Only the company total comes from the API. |
| Dark mode contrast | IMPLEMENTED | `login-dark.png` and the company-create name field assert text `rgb(244, 248, 253)` and field background `rgb(19, 40, 63)`. Dashboard logout asserts the same text color. `company-suspend-dark.png` and `plan-create-dark.png` are captured. |
| V2.1 styles.css, render.js, screens.js | PARTIAL | Layout, tokens, English/Gujarati title lines, and `highway-truck.png` were ported into React. The kit files are read-only and are not loaded by the app. |

## Shared shell

Corrected against `screens/light/companies.png` and `screens/light/dashboard.png`: navy sidebar, TransportPro mark, Workspace / Governance / Service groups, active blue item, chevrons, sidebar footer, 64px header, Platform breadcrumb, search chip, disabled notification button, theme and language controls, avatar initials, content padding, page footer.

Intentional differences: theme and language stay real `<select>` controls because the tests and the three locales depend on them. Log out stays a visible button. Planned and blocked destinations keep a second status line, so the sidebar is longer than the kit. Feature catalog, Profile, FASTag providers, and GPS retention stay reachable. The kit’s Design gallery is not a product route. Global search is not wired.

## Missing API contracts

These layouts keep the reference slots and show an unavailable or disabled state:

- Company status aggregates (active, trial, suspended). The list `meta.total` is the only platform-wide company count used.
- Plan name, member counts, and renewal date on a company.
- Company export, date-range filter, and extra filters.
- Subscription revenue, active-subscription total, renewal queue, growth series, and lifecycle breakdown.
- Plan subscriber counts, plan export, and plan date filter.
- Notification feed and global search.
- Remember-device and platform password reset on the sign-in form.

Company status and subscription status are not combined.

## Screens

| Screen | ID | Reference | Actual | Comparison | Status |
|--|--|--|--|--|--|
| Login | SA-LOGIN | `TransportPro_Super_Admin_UI_V2_1/screens/light/login.png` and `screens/dark/login.png` | `login-light.png`, `login-dark.png` | `login-light-comparison.png`, `login-dark-comparison.png` | PARTIAL |
| MFA | SA-MFA | `screens/light/mfa.png`, `screens/dark/mfa.png` | `mfa-light.png`, `mfa-dark.png` | `mfa-light-comparison.png`, `mfa-dark-comparison.png` | PARTIAL |
| Dashboard | SA-DASH | `screens/light/dashboard.png`, `screens/dark/dashboard.png` | `dashboard-light.png` (1440×900 viewport), `dashboard-light-full.png`, `dashboard-dark.png`, `live-dashboard-light.png`, `live-dashboard-dark.png` | `dashboard-light-comparison.png`, `dashboard-dark-comparison.png` | PARTIAL |
| Companies | SA-COMPANIES | `screens/light/companies.png`, `screens/dark/companies.png` | `companies-light.png`, `companies-dark.png`, `companies-mobile.png`, `live-companies-light.png` | `companies-light-comparison.png`, `companies-dark-comparison.png` | PARTIAL |
| Company create | SA-COMPANY-CREATE | `screens/light/company-create.png` | `company-create-light.png`, `company-create-dark.png` | `company-create-light-comparison.png` | PARTIAL |
| Company detail | SA-COMPANY-DETAIL | `screens/light/company-detail.png` | `company-detail-light.png`, `company-detail-dark.png` | `company-detail-light-comparison.png` | PARTIAL |
| Company suspend dialog | nearest company-suspend | `screens/light/company-suspend.png` | no open-dialog shot | none | PARTIAL |
| Plans | SA-PLANS | `screens/light/plans.png`, `screens/dark/plans.png` | `plans-light.png`, `plans-dark.png`, `live-plans-light.png` | `plans-light-comparison.png`, `plans-dark-comparison.png` | PARTIAL |
| Plan create | nearest `plan-editor.png` | `plan-create-light.png`, `plan-create-dark.png` | `plan-create-light-comparison.png` | PARTIAL. Not an exact V2.1 screen. |
| Plan detail and version history | nearest `plan-editor.png` | `plan-detail-light.png`, `plan-detail-dark.png` | `plan-detail-light-comparison.png` | PARTIAL. Not an exact V2.1 screen. |
| Feature catalog | nearest `feature-matrix.png` | `features-light.png`, `features-dark.png` | `features-light-comparison.png` | PARTIAL. Matrix columns are supported plans. Planned and synthetic rows are not a customer benefit. |
| Profile | SA-PROFILE | `screens/light/profile.png` | `profile-light.png`, `profile-dark.png` | `profile-light-comparison.png` | PARTIAL |
| Access denied | SA-DENIED | `screens/light/access-denied.png`, `screens/dark/access-denied.png` | `access-denied-light.png`, `access-denied-dark.png` | `access-denied-light-comparison.png`, `access-denied-dark-comparison.png` | PARTIAL |
| Not found | SA-NOT-FOUND | no matching PNG | `not-found-light.png`, `not-found-dark.png` | none | REFERENCE_MISSING |
| Blocked feature | no matching PNG | `blocked-light.png`, `blocked-dark.png` | none | REFERENCE_MISSING |
| Deferred destination | no matching PNG | `deferred-light.png`, `deferred-dark.png` | none | REFERENCE_MISSING |

### What changed on the pilot screens

Companies now has the eyebrow, title, Gujarati subtitle, description, Add company, disabled Export, four KPI cards, table card, compact search, status filter, disabled date range, disabled filters, columns Company / Company ID / Plan / Members / Status / Renewal, status pills, row menu, and pagination inside the card. Live data shows Maruti Logistics and Shree Transport. Active, trial, and suspended totals stay Unavailable. Plan, members, and renewal cells stay Unavailable.

Dashboard now uses Platform overview, the four reference KPI labels, two chart cards, and the renewals table. Only the company paginator total and the health check are live. Revenue, active subscriptions, the series, the lifecycle chart, and the renewal rows stay unavailable inside those cards.

### Remaining differences on every PARTIAL screen

- Header uses a search chip, a disabled bell, theme and language selects, and a Log out button. The kit uses an icon theme button and a profile menu.
- Sidebar includes implemented routes and status lines the kit does not draw.
- The growth chart is an unavailable panel. It does not draw a scale, month labels, or a series.
- Forms for company create, plan create, plan detail, MFA, profile, and access denied follow the shared card structure. They are not pixel copies of the longer reference forms.
- Dark viewport shots now exist for login, MFA, dashboard, companies, company create, company detail, plans, plan create, plan detail, feature catalog, profile, and access denied. Visual approval is still pending. `toHaveScreenshot` has no accepted baseline.

## Session check

The development session on port 5173 stayed on the dashboard and companies list across navigation and a theme change. Companies still listed the two live rows. That is the environment where the earlier session-cookie logout was fixed.

The disposable Playwright run (`transportpro_e2e`, Vite on 5174) later passed session reload, logout, MFA, and the planned-feature POST at **422** `saas_feature_not_operational`. That 401 was a missing `Origin` on `page.request`, recorded in `docs/API_PROGRESS.md`. It is not an open failure.

The 2026-11-26 visual spec checks document `scrollWidth` at 390, 768, 1024, and 1440, waits for headings and loaded rows, and compares reference and implementation images only after both have loaded. No screen is PASS.

## Acceptance corrections

The shared shell, login, MFA, dashboard, companies list, company detail, plans list, feature catalog, profile, and access denied were not redesigned.

The plan editor in `PlanCreatePage.tsx`, `PlanDetailPage.tsx`, `PlanEditor.tsx`, `VersionForm.tsx`, and `FeatureMatrix.tsx` uses tabs for overview, pricing, features, history, and preview. Form values stay in React state across tabs. Validation errors remain in an alert that can open the section they belong to. Save details and Save new version stay separate. Historical rows are read-only.

Company create uses compact two-column field grids inside each card. Unavailable fields stay disabled.

New screenshots, all under `super-admin/e2e/screenshots/phase-8a-2/`:

- `plan-create-light.png`, `plan-create-dark.png`, `plan-create-pricing-light.png`, `plan-create-features-light.png`
- `plan-detail-light.png`, `plan-detail-dark.png`, `plan-detail-pricing-light.png`, `plan-detail-features-light.png`, `plan-detail-history-light.png`
- `company-create-light.png`, `company-create-dark.png`, `company-create-390.png`, `company-create-768.png`, `company-create-1024.png`, `company-create-1440.png`
- `company-suspend-light.png`, `company-suspend-dark.png`

`toHaveScreenshot` candidates exist for the accepted screens. No baseline files were written. `updateSnapshots` remains `none`.

## Final UI polish

The accepted screens were not redesigned. Three corrections are in the current build:

- The sidebar uses a thin translucent scrollbar (`.sidebar-scroll`) and still scrolls independently. Collapsed and truncated menu labels expose the full name in a tooltip on hover and keyboard focus. Mobile navigation keeps the same scrollbar treatment.
- Plan preview is a subscription summary card bound to the form: name, code, monthly and yearly prices, trial, resource limits, and selected features. Blank prices stay Unknown. Blank limits stay Unlimited. Trial days stay blank until entered. No prices, limits, or trial defaults were added.
- Create plan disables Version history until the plan exists. Existing plans keep an enabled, read-only history tab. Save details and Save new version are unchanged.

Updated screenshots under `super-admin/e2e/screenshots/phase-8a-2/`:

- `plan-create-light.png`, `plan-create-dark.png`, `plan-create-preview-light.png`
- `plan-detail-preview-light.png`, `plan-detail-preview-dark.png`
- `dashboard-light.png` (thin sidebar scrollbar)

Preview baseline candidates are `plan-create-preview` and `plan-detail-preview`, alongside the earlier accepted-screen candidates. On 2026-11-26 the unapproved run was **14 failed**. Every failure is a missing `*-win32.png` snapshot. No baseline file was written. `updateSnapshots` remains `none`. No screen is PASS.

## Design freeze gate

The working design system is frozen in `docs/UI_DESIGN_FREEZE.md`. On 2026-11-26 the human approved the 14 light-theme 1440×900 candidates. Their Playwright baselines are written and `human_approval` is `approved` in `docs/ui-baseline-manifest.json`. `updateSnapshots` remains `none`. The verification run passed 14 tests. V2.1 reference PNGs were not overwritten.

Dark-theme and responsive screenshots remain evidence only. They are not baselines. Screens stay PARTIAL against the original V2.1 PNGs where `docs/PHASE_8A2_INTENTIONAL_DIFFERENCES.md` records a difference. That approval accepts the current design for continued development. It does not approve missing API behavior.

## Phase 8B screens

These rows are not approved baselines. Status is PARTIAL: the structure follows the V2.1 page, and the data follows the API. No original-reference row is PASS.

| Screen | Reference | Evidence | Comparison | Status |
|--------|-----------|----------|------------|--------|
| Subscriptions | `TransportPro_Super_Admin_UI_V2_1/screens/light/subscriptions.png` and `screens/dark/subscriptions.png` | `super-admin/e2e/screenshots/phase-8b/subscriptions-light.png`, `subscriptions-dark.png`, `subscriptions-390.png` | Reference PNG beside the evidence PNG. No comparison image was written | PARTIAL |
| Subscription detail | `screens/light/subscription-detail.png` and `screens/dark/subscription-detail.png` | `subscription-detail-light.png`, `subscription-detail-dark.png` | Reference PNG beside the evidence PNG | PARTIAL |
| Invoices and payments | `screens/light/invoices.png`, `screens/light/billing-payments.png`, and the dark pair | `billing-light.png`, `billing-dark.png` | One company page holds both tables | PARTIAL |
| Invoice detail | `screens/light/invoice-detail.png` and `screens/dark/invoice-detail.png` | `invoice-detail-light.png`, `invoice-detail-dark.png`, `invoice-detail-390.png` | Reference PNG beside the evidence PNG | PARTIAL |
| Audit log | `screens/light/audit-logs.png` and `screens/dark/audit-logs.png` | `audit-light.png`, `audit-dark.png`, `audit-390.png` | Reference PNG beside the evidence PNG | PARTIAL |
| Audit event | `screens/light/audit-event.png` and `screens/dark/audit-event.png` | `audit-event-light.png` | Reference PNG beside the evidence PNG. Dark event shot was not captured | PARTIAL |

Intentional differences:

- Phase 8B evidence was captured before the directory endpoint. Phase 8C counts come from `GET /platform/saas/subscriptions` and are not copied from the kit.
- Company status is a separate column from subscription status.
- Create, export, download, record payment, and manage renewal stay disabled.
- Trial extension sends `extra_days` only. Reason and notify-owner are not on the API.
- There is no plan-change list. Apply uses a stored request id.
- Invoice balance and received totals are not separate fields.
- Provider `test` is labeled synthetic. Payment payloads are not rendered.
- Audit meta is redacted on the server. IP addresses are not returned. `GET /platform/audit-events/{id}` opens one event directly.
- Phase 8C removes the Later phase label from Subscriptions and Audit and points Billing at the company billing list. That sidebar change is intentional. The 14 approved baselines were not overwritten.

## Phase 8C screens

These rows are not approved baselines. The dashboard, companies, and plans pages keep the frozen layout. Charts render only when the API reports activity. A missing summary stays Unavailable.

| Screen | Reference | Evidence | Comparison | Status |
|--------|-----------|----------|------------|--------|
| Platform overview | `screens/light/dashboard.png` and `screens/dark/dashboard.png` | `super-admin/e2e/screenshots/phase-8c/dashboard-light.png`, `dashboard-dark.png`, `dashboard-390.png` | Layout kept. KPI and chart values come from the mocked dashboard API. An empty series is not drawn | PARTIAL |
| Companies | `screens/light/companies.png` | Same evidence folder when captured | Plan, members, and expiry appear only from company summaries | PARTIAL |
| Plans | `screens/light/plans.png` | Same evidence folder when captured | Subscriber count appears only when the plan list sends it | PARTIAL |
| Subscriptions | `screens/light/subscriptions.png` | `e2e/screenshots/phase-8b/` until a new shot is stored | One directory request. Counts are not the current page | PARTIAL |

## Stop

React Native foundation, Mobile Phase 2 masters, and Mobile Phase 3 trips are in `mobile/` and are recorded in `docs/MOBILE_PROGRESS.md` and `docs/MOBILE_UI_FIDELITY.md`. Native screenshots are not captured, so mobile visual approval is pending. Phase 8C screenshots are not approved baselines. The eleven signed-in candidates were not overwritten. Mobile Phase 4 has not started.

## A2.1 mutation feedback · 28 November 2026

Reviewed the light and dark V2.1 company `fastag` and `compensation-approval` PNGs and their `screens.js` source. M22-FT-09, M22-FT-12 and M22-FT-14 use the V2.2 specs and existing list screens. The dark Android captures show the existing list and action placements with guarded controls and feedback. The V2.1 wallet card is a neighboring screen reference. M22-DC-03 retained its existing form layout. Native compensation and light theme were outside this verification. Visual comparison remains partial. [FASTag approval](mobile-audit/evidence/a2-1/04-link-approved.png) · [Statement error](mobile-audit/evidence/a2-1/02-upload-error.png)

## Super Admin B1 · 28 November 2026

Compared mocked Chrome captures at 1440×900 in light and dark against the V2.1 login, plan editor, feature matrix, subscription detail and invoice detail references. Login retains the split panel. Plan creation and detail retain the existing tabbed editor. Subscription and invoice retain four summary cards and paired detail panels. Invoice payment fields correctly show unavailable with an unlinked company payment. These are screen-structure checks. Human baseline approval remains pending. Captures were inspected from temporary storage.

## Super Admin B2 · 28 November 2026

Compared 1440×900 mocked Chrome captures in light and dark with the dashboard, companies and subscription-detail V2.1 references. The dashboard retains its date fields and KPI row during a range error. The directory retains its KPI and table layout when the count is unavailable. Unresolved entitlement labels fit in the existing panel. The shell displays a preference-save error and retry above the page content. Screenshots were inspected in temporary storage. No baseline was written.

## Super Admin C3.1 · 28 November 2026

Live captures at 1440×900 in light and dark, stretched to full height, from a production build against the isolated API with synthetic data. References: `TransportPro_Super_Admin_UI_V2_1/screens/{light,dark}/`. Evidence: `docs/admin-audit/evidence/c3-1/<role>-<screen>-<locale>-<theme>-<width>.png`. Google Fonts was blocked, so weights 500 and 700 are browser substitutes. V2.1 has no read-only variant. No baseline or V2.1 PNG was written.

| Screen (reference) | Differences observed | Status |
|---|---|---|
| Companies (`companies`) | Support: Add company disabled. KPI hints and page-local search differ. | PARTIAL |
| Create company (`company-create`) | No invitation banner or Gujarati subtitle. Owner mobile and temporary password replace Create & invite, although V2.1 says invitation only. Support: notice, Save disabled. | PARTIAL |
| Company detail (`company-detail`) | No Edit company, information banners or Gujarati subtitle; extra profile rows. Support: notice, Suspend disabled. Hint wording C31-03. | PARTIAL |
| Plans (`plans`) | Server amount strings and limit column names. Support: New plan disabled. | PARTIAL |
| Plan create and detail (`plan-editor`) | Tabbed layout instead of two cards, no banner, Cancel or Gujarati subtitle. Support: notice, save and status buttons disabled. | PARTIAL |
| Subscription detail (`subscription-detail`) | Adds usage, entitlements, history and lifecycle actions; Manage renewal disabled; trial price shows Unknown. Support: notice, all actions disabled. | PARTIAL |
| Company invoices (`invoices`) | Per company, no Company column; Record payment disabled in place of Create invoice; added payments table with the Invoice column (B1-S2). | PARTIAL |
| Invoice detail (`invoice-detail`) | No Method or Verified by; received and balance unavailable. Shows only the linked payment. | PARTIAL |

Shared: the dark theme's status pills render lighter than the V2.1 dark pills, and the header labels support users "Super Admin" (C31-01). At 390 px, subscription detail and invoices have no horizontal page overflow; tables scroll inside cards. Hindi and Gujarati read-only notices were captured in dark on company detail and need human language review.

## Super Admin C3.2 · 28 November 2026

Live captures from a production build against the isolated API, synthetic data, Google Fonts blocked. Evidence: `docs/admin-audit/evidence/c3-2/`. No baseline or V2.1 PNG was written.

| Screen (reference) | Differences observed | Status |
|---|---|---|
| Platform users (`platform-users`), light and dark | Adds Sessions & devices button, role filter, delivery notice and an Invitations table. Roles are Super Admin and Support only; status reads Deactivated rather than Suspended. Export, date range and filters disabled. | PARTIAL |
| Invite platform user (`platform-user-invite`), light and dark | Expiry 72 hours (owner decision D2) instead of 48; delivery notice; role is a select. | PARTIAL |
| Sessions & devices (`sessions`), light and dark | Hash reference instead of SES numbers; IP under device; no revoked history. Review sessions, search, date range and filters disabled; no status filter; adds Platform users button. | PARTIAL |
| MFA (`mfa`), light | Existing layout kept: no Gujarati line or full-width button. Adds setup text, Set up button only when needed, and Back to sign in. | PARTIAL |
| Accept invitation | No V2.1 reference; uses the sign-in panel. | NO REFERENCE |

Shared: the sidebar no longer marks Users & roles "Later phase", which affects approved light baselines showing the sidebar. Hindi and Gujarati platform-user captures and all new strings need human language review. At 390 px, users, invite and sessions have no horizontal page overflow.

## Free access · 7 December 2026

Company detail and subscription detail gain a Free access card (five actions and history); company and subscription lists gain an Access badge column and filter. Built from the frozen components. Captured in a real browser against the local Super Admin with a mocked API, light and dark, desktop and 390 px. No matching V2.1 reference screen exists for the new card, so there is no fidelity comparison for it, and no baseline was written or changed. Visual approval is pending. The mobile subscription screen change was not captured.

## UI corrections · 2 December 2026

Report catalog cards now follow the V2.1 nine-card grid: icon, title, hint, and an open link. Sync health and service health stay on the grid and are labeled Deferred. Notification and support pagination uses Previous and Next. Audit export, user export, session review, and session search are labeled deferred instead of looking like working buttons. The 14 approved light baselines were not edited. The Super Admin browser session was signed out, so a new signed-in screenshot was not captured.

## Super Admin MFA setup · 29 November 2026

Compared with V2.1 `mfa`: the sign-in panel is unchanged. First-time setup, which V2.1 does not show, adds the QR code, manual key, copy button and six-digit field. Captures with the QR and key masked: `docs/admin-audit/evidence/mfa-fix/`. Status: PARTIAL. No baseline was written.

## Super Admin C3.3 · 28 November 2026

Live captures, isolated API, synthetic data, Google Fonts blocked. Evidence: `docs/admin-audit/evidence/c3-3/`. No baseline or V2.1 PNG was written.

| Screen (reference) | Differences observed | Status |
|---|---|---|
| Roles & permissions (`roles-permissions`), light and dark | Two roles instead of four; rows follow enforced grants; active counts in headers; no row menus or pagination; Platform users button. | PARTIAL |
| Profile (`profile`), light and dark | Keeps the approved layout (list rows, "Platform profile", no Gujarati subtitle, Save or Cancel). Adds Change password, session link and a recovery-codes card. | PARTIAL, baseline approval needed |
| MFA recovery code entry and one-time code list | No V2.1 reference; uses the sign-in panel. | NO REFERENCE |
| Step-up dialog, platform users menu | No V2.1 reference; shared dialog styling. | NO REFERENCE |

Roles and profile were captured in Hindi and Gujarati; the new strings need human language review. Roles, profile and users have no horizontal page overflow at 390 px.

## Super Admin redesign · 7 December 2026

Owner-requested redesign of every implemented Super Admin screen on one shared token and component system. Uncommitted, awaiting visual approval.

Evidence (git-ignored, `super-admin/visual-review/redesign/`): `live/` (every signed-in route at 1440, 1280, 768 and 390, light and dark), `live-hi/` and `live-gu/` (1440 and 390, light), `live-public/` (signed-out pages), `live-flows/` (free-access workflow dialogs), `macos-candidates/` (the 14 baseline screens, mocked data), plus the earlier mocked `before/`, `after/` and `after-interactions/`. The `live*` captures use the local Laravel API and QA data; email addresses, phone numbers and IP addresses are blanked in the pictures.

Verified against the local API with the QA platform accounts: all signed-in routes; grant, extend, feature and limit change, revoke and convert to paid on `QA-BROWSER-ACCESS` only (left on lifetime free access as it started; one unpaid QA invoice was issued by the convert step); the support role is read-only in the interface and refused by the server.

Compared by eye with the V2.1 light PNGs (18 screens) and part of the dark set. Corrected from that comparison: the blue active navigation item, the sidebar gradient and the blue sign-in panel.

Remaining intentional departures from V2.1 and the frozen design:

- Regrouped navigation; Profile in the profile menu; collapsible sidebar.
- Breadcrumbs replace the page eyebrow; page title 29 to 22 px; card radius 15 to 12 px; sticky 56 px header; compact stat and report cards.
- No header search; no truck or shield art in empty and blocked states.
- Dashboard shows bar and share charts from API figures instead of the line and donut illustrations.
- Disabled Date range and Filters buttons removed; feature edit and ticket create are dialogs; settings policies shown as badges.
- Subscription actions grouped; cancelling a subscription asks for confirmation; success toasts.
- On phones and narrow tablet columns table rows are cards.

The 14 approved light baselines are `-win32`; none was written, updated or approved. On macOS those 14 Playwright tests fail for want of a baseline. Status: PARTIAL, human approval needed.

Hindi and Gujarati strings are complete (no missing or untranslated keys by script) but need a native speaker's review. Text the API sends (notification titles, plan and feature names) stays in English.

### Premium refinement · 7 December 2026

Owner feedback on the exported screenshots. Departures added on purpose:

- No Gujarati title line beside English titles; only the selected language is shown.
- Planned and blocked screens moved into a collapsed "Coming soon" sidebar section.
- Dashboard: three leading metrics and six supporting ones; line, ring, column and ranked-bar charts with tooltips.
- Rupee amounts show as ₹ with Indian grouping; digits are not rounded.
- Company and subscription lists: initials, separate company status and subscription access, one expiry column.
- Subscription detail: access banner, tabs, and only the actions that fit the state.
- Unavailable-export notes, the sign-in "Remember me" and "Forgot password" controls removed.

Verified against the local Laravel API on the same day, with the QA platform admin activated for the run and deactivated after it:

- Dashboard figures, charts and both lists match the API responses.
- Free access grant, extend, features and limits, convert and revoke ran on `QA-BROWSER-ACCESS` only; it ends as lifetime free access with 22 features and no limits. Converting left one more unpaid QA invoice.
- Fixed from live data: the pending-payment banner read "No subscription"; invoice and plan-change controls showed without a subscription; revoked free access offered only Suspend; tables were cut off at 1280px.
- All 35 screens checked at 1440, 1280, 768 and 390px, light and dark.
- Hindi and Gujarati: consistent terms for subscription, invoice, access, free, plan, user, session and authenticator; renewal help text, plan list note and one wrong Gujarati word corrected. A native speaker has not reviewed them.

Checks: typecheck, lint, 69 unit tests, build, 13 browser tests. The 14 baseline tests fail on macOS for want of a baseline; no baseline is approved.

Finding, not changed (backend): `PlatformAnalyticsService::currentSubscriptions()` does not exclude soft-deleted companies. No company is soft-deleted locally and the API offers no delete, so counts are correct today.

### Owner approval and final refinements · 7 December 2026

The owner approved the redesign from the 495-screenshot set and asked for these refinements, now made:

- Gujarati uses everyday business terms; known feature names and groups show in Hindi and Gujarati. Feature codes and administrator-renamed features are unchanged. No native speaker has reviewed either language.
- Usage reads as used against a limit, including zero and unlimited. Company status is labelled apart from subscription access.
- A past or too-early free access end date shows an error on the field. A server refusal scrolls into view.
- Long dialogs and sticky action bars checked at 390px wide, 844, 667 and 568px high.
- Screenshots recaptured only after data had loaded.

Baselines: the 14 macOS light renders were reviewed one by one and accepted, as `docs/ui-baseline-manifest.json` records. The dashboard baseline test now supplies figures, so it covers the approved dashboard rather than its unavailable state. The Windows renders are superseded and still need new approved renders.

Checks: typecheck, lint, 71 unit tests, build, 27 browser tests.

## Mobile simplification — 8 December 2026

Home, entry forms, step forms, menus and trip detail changed for client usability, using the existing components and tokens. They intentionally differ from the V2.1 PNGs. Emulator screenshots are in the git-excluded review zip. No baseline was written or changed; visual approval is pending.

Final UAT round: diesel bill-amount switch, expense category tiles, pump form in 2 steps, Profile logout row, staff read-only posted diesel. Emulator screenshots in `TransportPro_Mobile_UAT_Changed_Screens.zip` (git-excluded), English light, Gujarati light and Hindi dark at 1.3× text. Not compared with a V2.1 PNG baseline; visual approval pending.

UAT-013: the pump form is one screen with a "More details" fold, and the diesel rate box is labelled as the bill's rate with a "Last paid here" line. Emulator screenshots in `TransportPro_Mobile_UAT013_Pump_Diesel.zip` (git-excluded), English, Gujarati and Hindi light. Visual approval pending.

Consolidated final round: App Login switch on the driver form (existing card and input components, React Native switch with a white knob in both themes), App Login card on driver details with bottom-sheet keypad, diesel litres and rate side by side (stacked below 380dp or above 1.15× text), refused-entry correction form with the field marked in the error colour. Emulator screenshots in `TransportPro_Final_Mobile_UAT_Review.zip` (git-excluded): English, Gujarati and Hindi light, Gujarati dark at 1.3× text. The physical vivo (Expo Go) screenshots are in the same zip: side by side at normal text, stacked at 1.3×. Not compared against a V2.1 reference: no V2.1 screen covers these. Visual approval pending.

UAT-017 unified sign-in: one login screen, shared PIN input with the native number keyboard (replaces the custom keypad), three-step registration, Forgot PIN, Set your PIN, Security, App Login card and sheet, using the existing components. The role and welcome screens were removed by the approved policy, so these screens differ from V2.1. Physical vivo screenshots in `TransportPro_UAT017_Review.zip` (git-excluded). No baseline written or changed; visual approval pending.

UAT-018 round: Activity log and record History (new, no V2.1 reference exists), "Not in your plan" state on the dashboard and Accounts cards (existing cards, unchanged layout). Android emulator screenshots in `TransportPro_UAT018_Final_Review.zip` (git-excluded): English, Gujarati and Hindi light. Dark theme and physical phone not captured. No baseline written or changed; visual approval pending.

UAT-020: field error text and red field border on trip, load and entry forms use the existing field components; one secondary button "Link this driver and save" with the existing confirmation dialog. Emulator screenshots, Gujarati light, in `TransportPro_UAT020_Review.zip`. No baseline written or changed.

## Release 0.3.0 PIN migration screens (8 December 2026)

Set your PIN (now: number, current password, PIN twice) and Login (the email-and-password row is now apart). Existing frozen components only; no V2.1 screen covers this migration. Android emulator, light theme, English. Dark theme, Hindi, Gujarati and a physical phone not captured. No baseline written; human approval pending.
