# Phase 4D — Remuneration & distribution engine

## Goal

Configurable, multi-stage partner distribution calculation with immutable run snapshots. **No journal posting** of monthly distributions until closing / statutory decisions (DR-A01, DR-A09, DR-A17, DR-A18, DR-A16) are resolved — typically Phase 4F+ with posting contract reserved.

## In scope

- Scheme + versioned stages/members (vehicle or vehicle group).
- Direct % and sequential remuneration → residual engines.
- Positive and negative distributable amounts.
- BCMath calculation; deterministic remainder reconciliation (provisional last-member rule pending DR-A17).
- Preview / calculate / lock snapshot APIs.
- Readiness validation (including advisory exclusivity flags for DR-A18).
- Permissions and driver denial.
- Golden synthetic fixtures from verified workbook formulas.

## Out of scope

- Actual distribution journal posting to partner current / remuneration expense.
- Incomplete month finalization (DR-A16).
- Historical workbook distribution import (4G).
- Phase 4E loans/FASTag/salary journals.
- Frontend.

## Posting contract (future)

`POST .../distribution-runs/{id}/attempt-post` → `distribution_posting_policy_blocked` until CA policies approved. Finalized calculation snapshots remain queryable and immutable.
