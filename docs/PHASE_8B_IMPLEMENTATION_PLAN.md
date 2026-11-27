# Phase 8B implementation plan

**Status:** Implemented and stopped at the approval gate on 2026-11-26. Phase 8C has not started. React Native has not started.

Phase 8A.2 light-theme baselines stay approved. `updateSnapshots` stays `none`. The 14 baselines were not overwritten. Dark and responsive shots, including the new Phase 8B evidence, are not baselines.

## What shipped

Super Admin screens reuse the frozen shell, cards, tables, and dialogs. No new business route or migration was added. OpenAPI **0.19.3** documents the existing response bodies (ADR-051).

| Screen | Route | API |
|--------|-------|-----|
| Subscription directory | `/subscriptions` | `GET /platform/companies` plus `GET /platform/saas/companies/{company}/subscription` for each loaded company |
| Subscription detail | `/subscriptions/:companyId` | subscription, usage, subscription-events, billing |
| Company billing | `/subscriptions/:companyId/billing` | `GET /platform/saas/companies/{company}/billing` |
| Invoice detail | `/subscriptions/:companyId/invoices/:invoiceId` | the same billing payload, found by id |
| Audit log | `/audit` | `GET /platform/audit-events` |
| Audit event | `/audit/:eventId` | the loaded audit page, found by id |

Actions on the detail screen: extend trial, suspend, reactivate, apply a known plan-change request, and enable enforcement. Each uses a confirmation dialog and disables the confirm button while the request is in flight.

## What stayed unavailable

- Platform-wide subscription, trial, due, and expired totals. There is no subscription index, so those cards are Unavailable.
- Create subscription, exports, invoice download, record payment, and manage renewal. No platform route exists for them.
- A plan-change queue. Apply requires an id the server already stored.
- Grace periods, proration, repeat trials, automatic charges, refunds, and downgrades. Configuration flags are display-only.
- Live payment gateway. Provider `test` is labeled a synthetic payment. `request_payload` and `verified_payload` are not rendered.
- Audit edit or delete. IP addresses are not shown. Secret-like meta keys are replaced with `[redacted]` in the UI.
- Support-access grants, FASTag provider configuration, GPS retention, map/ETA, and Phase 8C dashboard aggregates.

The sidebar items for Subscriptions and Audit still show the Later phase line. Changing that line would change the 14 approved screenshots. The links themselves open the new pages.

## Approval

New screenshots under `super-admin/e2e/screenshots/phase-8b/` are evidence. They are not approved baselines. Do not start Phase 8C until a human approves that work.
