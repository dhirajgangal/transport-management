# Phase 8C implementation plan

**Status:** Implemented and stopped at the approval gate on 2026-11-26. React Native has not started. Live payment providers have not started.

## What shipped

Read-only platform APIs, OpenAPI 0.19.4, ADR-052:

- `GET /api/v1/platform/dashboard`
- `GET /api/v1/platform/company-status-counts`
- `GET /api/v1/platform/saas/subscriptions`
- `GET /api/v1/platform/saas/company-summaries`
- `GET /api/v1/platform/audit-events/{auditEvent}`

The current subscription is the newest row per company. Contracted MRR uses that row's price snapshot, divides a yearly snapshot by 12 with decimal arithmetic, and keeps currencies separate. Provider `test` is synthetic. Period expirations are not automatic renewals. Audit metadata is redacted on the server. Stored audit rows are unchanged. Payment payloads are not returned.

The Super Admin dashboard, subscription directory, company summaries, plan subscriber counts, billing company picker, and audit detail use these reads. Search, notifications, support access, FASTag, GPS retention, and payment-provider settings stay unavailable. Profile locale and theme remain the supported preferences.

Platform SaaS queries bypass the tenant global scope and filter by `company_id`. Index `saas_sub_status_period_idx` was added.

## Still out

- React Native.
- Live payment gateway, card storage, automatic charging, and mark-as-paid.
- Proration, grace periods, repeat trials, refunds, and unapproved downgrades.
- Currency conversion.
- Live FASTag synchronization, GPS retention configuration, map and ETA providers, and support-access grants.
- Tenant accounting posting and closing policy.

## Visual gate

Sidebar labels for Subscriptions, Billing, and Audit changed because those destinations are implemented. That is an intentional difference from the 14 approved light baselines. Do not overwrite those baselines. New screenshots are evidence, not approved baselines. `updateSnapshots` stays `none`.
