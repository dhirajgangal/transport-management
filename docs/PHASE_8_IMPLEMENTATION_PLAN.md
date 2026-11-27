# Phase 8 implementation plan

**Status:** Phase 8A is implemented and stopped at the approval gate. Phase 8B is not started. See `PHASE_8B_IMPLEMENTATION_PLAN.md`.

Phase 7 already ships login, MFA, shell, dashboard, companies, and profile. Phase 8A adds plans and the feature catalog on the same app.

## Phase 8A — done

| Screen | Route | Endpoints |
|--------|-------|-----------|
| Plan list | `/plans` | `GET /platform/saas/plans` |
| Create plan | `/plans/new` | `POST /platform/saas/plans` |
| Plan detail, versions, matrix, preview | `/plans/:planId` | `PATCH /platform/saas/plans/{plan}`, `POST .../versions` |
| Feature catalog | `/features` | `GET /platform/saas/features` |

`POST /platform/saas/features` exists. The catalog screen does not offer a control that promotes a planned code. The server still rejects that change.

## Phase 8B — not started

Company subscription, usage, billing events, trial extend, suspend/reactivate, and the audit log. Those APIs exist. Do not start them without approval.

## Stay blocked

SA22-01/02 FASTag provider catalog, SA22-05 full integration health, SA22-06/07 support-access grants, SA22-09 GPS retention, SA22-10 payment providers.

No live payment gateway, live FASTag bank, or map/ETA provider. No React Native in Phase 8.
