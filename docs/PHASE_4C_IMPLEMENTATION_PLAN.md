# Phase 4C implementation plan — DONE (gate)

## Goals (shipped)

1. Partner capital accounts + contribution/withdrawal/opening/adjustment (+ journals 3100).
2. Partner current accounts (GL 2400) — separate from capital (ADR-032).
3. Vehicle acquisition investment-basis capture; capitalize blocked (`capitalization_policy_blocked`) until DR-A11.
4. `capital.read` / `capital.manage`; drivers denied; staff read-only.
5. Tests: capital journals, acquisition ≠ asset, current ≠ capital, tenancy, ADR-037 snapshot preservation.

## Still open

- DR-A11: what portion of investment basis is capitalized asset
- Distribution finalize (4D)

## Out of scope (next)

4D distribution, 4E loans/FASTag/salary journals, 4F close, 4G import, frontend.
