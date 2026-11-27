# FASTag Integration Requirements (Phase 6.2A)

**Status:** Manual-first multi-bank foundation implemented. Live bank APIs disabled until official access.

## Critical rule

FASTag bank API integration is **optional**. TransportPro must operate with:

- No bank API / no connection / no credentials
- Temporary provider outage
- Auto-sync not in subscription plan

Manual FASTag accounting is independent of automatic synchronization.

## Supported company configurations

- One bank for all vehicles
- Different banks per vehicle
- Multiple accounts at the same bank
- Shared wallet for multiple vehicles
- Individual wallets
- Historical tag/account changes (effective-dated mappings)

## Phase split

| Phase | Scope |
|-------|--------|
| **6.2A** | Manual ledger + multi-account/provider foundation + synthetic adapter + reconciliation contracts |
| **6.2B** | Auto sync, statement import matching, authorized live adapters (when available) |

See `PHASE_6_2B_IMPLEMENTATION_PLAN.md`.
