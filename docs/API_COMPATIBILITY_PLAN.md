# API compatibility plan (Phase 3.1A)

Current contract: **OpenAPI 0.4.0** (Phase 3 Ready endpoints only).

## Rules

1. Do not document unimplemented endpoints as Ready.
2. Additive changes preferred; breaking changes require version note + mobile handoff.
3. Drivers continue to receive stripped commercial fields via `FieldVisibility`.

## Phase 3.1B — proposed additive changes

| Change | Compat approach |
|--------|-----------------|
| `GET/POST /trips` include optional `loads[]` | Absent loads → legacy single-freight behavior |
| `trips.freight_amount` | Remains; server = sum(loads) when loads exist |
| `trips.party_id` | Deprecated for multi-load but still returned (primary/first load) |
| New `/trips/{id}/loads` CRUD | New routes only |
| Load origin/destination / `is_empty_travel` | Additive load fields (ADR-034) |
| `GET /trips/{id}/round-trip-report` | Additive report data contract (no Excel binary yet) |
| Contribution `profitability_complete` / `known_freight_subtotal` | Additive preview fields |
| Freight calculate `POST /freight/quote` | New |
| Vehicle groups CRUD | New |
| Partner `partner_type` | Additive field |

Proposed contract version when implemented: **0.5.0**. One parent trip with N loads is the round-trip model — clients must not treat each load as a separate trip resource.

## Phase 4A–G — proposed (not Ready)

Ledgers, payments, periods, distributions, capital, loans, FASTag, import — all new paths under `/api/v1/...`. Mark **Planned** in API.md until tests pass.

## Idempotency

Extend Idempotency-Key to new financial creates (payments, distribution finalize, import post).

## Offline sync (Phase 5 dependency)

- Bootstrap must include load schemas once 3.1B ships.
- Tombstones for loads/expenses.
- Conflict codes for locked periods and freight dual-write attempts.

## Deprecation timeline (proposed)

| Field | Soft deprecate | Remove no earlier than |
|-------|----------------|------------------------|
| Relying on trip-only freight without loads | 3.1B | After mobile Phase 4 adopts loads + 2 minor API versions |
| Dual posting of trip+load freight | Never allowed | N/A |
