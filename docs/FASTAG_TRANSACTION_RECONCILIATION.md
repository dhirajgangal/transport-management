# FASTag Transaction Reconciliation

Statuses: `unmatched` | `match_suggested` | `matched` | `partially_matched` | `duplicate` | `conflict` | `review_required`

## Individual

Score signals: external id, verified vehicle, timestamp window, plaza. **Equal amount alone is insufficient.**

## Approve

- Default: link evidence only (`create_journal=false`)
- Explicit `create_journal=true` for previously unrecognized individual tolls → single `FastagAccountService::postToll`
- Already recognized / aggregates → **no second expense**
- Period locks enforced

Tables: `fastag_reconciliation_links`, allocations for aggregates.
