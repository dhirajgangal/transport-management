# Super Admin design freeze — Phase 8A.2

Recorded 2026-11-26. This freezes the working Super Admin design system for later feature work. It does not visually approve any screen against the original V2.1 PNG. No original-reference row is PASS.

Phase 8B screens remain evidence, not baselines. Phase 8C is implemented and stopped for approval. Sidebar status labels for Subscriptions, Billing, and Audit changed with the implemented routes. Do not overwrite the 14 approved light baselines for that change. React Native has not started.

## What is frozen

Later phases reuse this system. They do not redesign it and they do not change global styling unless a screen cannot be built from the existing components.

- TransportPro branding and the premium navy sidebar, including the thin scrollbar and full-label tooltips.
- Header and navigation.
- Blue palette: primary `#1264E8`, accent `#38BDF8`, success `#059669`, canvas `#F1F7FD`, dark `#101E34`, dark card `#172C46`.
- Typography, spacing, cards, tables, forms, and dialogs in `super-admin/src/components`.
- Tabbed plan editor and the subscription summary preview.
- Responsive layout.
- Light, dark, and system themes.
- English, Hindi, and Gujarati.
- Existing premium icons and `highway-truck.png`.

Original V2.1 PNGs in `TransportPro_Super_Admin_UI_V2_1/` and `TransportPro_Mobile_UI_V2_1/` stay read-only.

The rule is `.cursor/rules/ui-fidelity.mdc`.

## Visual baselines

Fourteen light-theme, 1440×900 screenshots were explicitly approved on 2026-11-26. Their Playwright baselines are in `super-admin/e2e/phase-8a-2-visual.spec.ts-snapshots/` and listed in `docs/ui-baseline-manifest.json`.

Approved screenshot count: **14**.

`updateSnapshots` is `none`. A later baseline is created only after a human approves that exact screenshot. Do not overwrite `TransportPro_Super_Admin_UI_V2_1/` or `TransportPro_Mobile_UI_V2_1/`.

Dark-theme PNGs under `super-admin/e2e/screenshots/phase-8a-2/*-dark.png` are evidence only. Responsive PNGs at 390, 768, 1024, and 1440 are evidence only. Neither set is a Playwright baseline.

The regression check is:

```powershell
npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "approved light baseline" --workers=1
```

On 2026-11-26 that command passed **14** tests in 24.0s with snapshot updates disabled. TypeScript, ESLint, Vitest (12 tests), the production build, mocked Playwright (8 tests), and live Playwright (5 tests on `transportpro_e2e`) also passed. Phase 8A.2 is complete for this approved set.

## Intentional differences

See `docs/PHASE_8A2_INTENTIONAL_DIFFERENCES.md`. The main ones:

- Kit sample revenue, subscription, and renewal figures are not shown. The dashboard company total is the paginator total.
- The growth chart is an unavailable panel. It has no axis scale and no month labels.
- Company create leaves legal name, locale, plan, and renewal unavailable. Password stays because the API requires it.
- Company detail leaves members, vehicles, renewal, subscription, and support access unavailable.
- Planned features and `fastag.sync.synthetic` are not customer benefits.
- Access denied stays outside the shell.
- Profile password change and session management stay unavailable.
- English keeps the kit Gujarati title line. Hindi does not show that Gujarati line.
- Theme and language stay real selects. Search and notifications are not wired.
- The sidebar lists implemented routes plus blocked and later-phase items.

## Pending API dependencies

These slots stay in the layout and stay unavailable until an API exists. Do not invent the values.

- Platform-wide active, trial, and suspended company totals.
- Company plan name, member count, vehicle count, renewal date, subscription, and support access.
- Company export, date-range filter, and extra filters.
- Subscription revenue, active-subscription total, renewal queue, growth series, and lifecycle breakdown.
- Plan subscriber counts, plan export, and a plan list date filter.
- Notification feed and global search.
- Remember-device and platform password reset on sign-in.
- Profile password change and session management.
- FASTag provider catalog, integration health, support-access grants, GPS retention, and payment-provider configuration (SA22 blocked panels).

Accounting blockers B-19 through B-22 and SaaS commercial blockers stay in `docs/BLOCKERS.md`. They are not resolved by this freeze.

## Phase 8B

Phase 8B reuses this shell. Its screenshots in `super-admin/e2e/screenshots/phase-8b/` are evidence only. They are not baselines, and the 14 approved light baselines were not overwritten.

The subscription directory does not invent platform totals. Billing stays per company. Renewal, download, export, and record-payment stay disabled. The sidebar Later phase line on Subscriptions and Audit stays so those 14 baselines remain valid.

Dark-theme and responsive screenshots are not regression baselines.
