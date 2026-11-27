# Partner distribution (Phase 4D)

## Status

**Implemented:** configurable schemes, multi-stage BCMath calculation, immutable run snapshots, readiness validation, restricted APIs.

**Blocked:** journal posting to partner current / remuneration accounts (`distribution_posting_policy_blocked`) until DR-A01, DR-A09, DR-A16, DR-A17, DR-A18 and monthly close (Phase 4F+).

## Engine (ADR-023 / ADR-032)

- Targets: individual `vehicle` or `vehicle_group`.
- Versioned stages with `original_result` or `remaining_result` basis.
- Methods: `percentage`, `equal_split`.
- Same partner may appear in multiple stages (separate line items + consolidated totals).
- Signed negatives preserved.
- Rounding: half-up per line; last member of each stage absorbs remainder (**provisional** pending DR-A17).
- Ownership / capital / profit-sharing / remuneration configs remain independent — schemes never derive % from ownership or capital.

## Tables

`distribution_schemes`, `distribution_scheme_versions`, `distribution_stages`, `distribution_stage_members`, `distribution_runs`, `distribution_run_items`.

## Permissions

| Permission | Owner | Staff | Driver |
|------------|-------|-------|--------|
| `distribution.schemes.read` | Y | via accounting.read path limited | N |
| `distribution.schemes.manage` | Y | N | N |
| `distribution.runs.finalize` | Y | N | N |
| `partners.distribute` | Y (legacy alias) | N | N |

Staff cannot create schemes or calculate runs. Drivers denied entirely.

## Posting contract (future)

`POST /api/v1/accounting/distribution-runs/{id}/attempt-post` always returns `distribution_posting_policy_blocked` in Phase 4D. Snapshot lock does **not** create journals.
