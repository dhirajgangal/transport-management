# Excel import strategy (Phase 3.1A — design only)

**Do not execute production imports in Phase 3.1A.**

## Goals

Migrate historical workbook data into TransportPro with auditability, idempotency, and explicit human approval before any financial posting.

## Architecture

```
ImportBatch (company-scoped)
  ├── ImportWorkbook (filename hash, sheet list)
  ├── ImportSheet
  ├── ImportRow / ImportCell (raw + formula + cached)
  ├── ImportMapping (entity links)
  ├── ImportIssue (errors/warnings)
  └── ImportPostingPlan → apply only after approve
```

## Capabilities

| Capability | Behavior |
|------------|----------|
| Tenant scope | Fail closed; batch belongs to one company |
| Identification | Workbook hash + sheet name + row/cell refs |
| Preservation | Store raw value, formula text, cached value |
| Formula compare | Flag formula vs cached mismatch |
| Preview | Dry-run entities + journals; no post |
| Duplicates | Fingerprint by sheet/row/natural key |
| Invalid dates | Quarantine (e.g. `25-03-256`, `23-15-25` seen in sheets) |
| Vehicle identity | Mapping UI for `GJ 14 Z 4680` vs `GJ-14-AT-4680` — no silent merge |
| Partner identity | Explicit map; no name fuzzy auto-merge |
| Missing vs zero | Distinguish blank vs 0 |
| Scheme history | Map month blocks to distribution scheme versions |
| Monthly/annual recon | Compare imported totals to sheet cached totals |
| Idempotent | Re-run same batch fingerprint = no duplicate posts |
| Approval | Owner (or delegated) must approve posting plan |
| Rollback | Compensating reversal journals; keep import audit |

## Phased import order (recommended)

1. Vehicles, partners, drivers, pumps, parties (masters)
2. Capital opening + vehicle acquisition basis (non-posting or opening journals)
3. Historical distribution schemes (config only)
4. Trips/loads/diesel/expenses (operational)
5. Opening AR/AP/cash
6. Optional: recreate monthly distributions as finalized snapshots after recon

## Security

- Files private disk; tenant path; virus/size/type checks
- Never log full cell dumps with PII in application logs
- Raw workbooks never committed to git (`/references/` ignored)
