# Regression test plan (from Phase 3.1A)

## Baseline (recorded 2026-11-24, Phase 3.1A)

| Check | Result |
|-------|--------|
| `php artisan test` | **PASS** — 67 tests, 291 assertions |
| `composer lint` (Pint `--test`) | **PASS** |
| `composer analyse` (PHPStan) | **PASS** — 0 errors |
| DB | `transportpro_testing` only for tests |

## Must remain green after every 3.1B / 4.x change

### Tenancy & auth

- Cross-company read/write deny
- Driver field stripping (freight/profit/balances)
- Token revoke on suspend
- Tenant context fail-closed

### Masters

- Vehicle partnership active profit totals 100%
- Pump rate history immutable
- Document private download

### Operations

- Trip lifecycle transitions
- Idempotency replay + conflict
- Diesel amount = litres × rate
- Odometer chronological rules
- Profit preview permission (`reports.profit.read`)

## New suites required (by phase)

| Phase | New tests |
|-------|-----------|
| 3.1B | Load CRUD; freight sum = trip freight; shared expense not duplicated; group tenancy; legacy backfill; **ADR-034 Amreli round-trip fixture** (1 parent / 4 freights / 53000−28200=24800); missing freight incomplete; empty travel; idempotent expense replay; cross-company deny; **ADR-037** compensation defaults 900/1400, multi-day (>7) quotes, greasing/travel fare, advance excluded from profit |
| 4A | Journal balance; source uniqueness; period lock blocks writes |
| 4B | Partial allocation; payment ≠ invoice double count |
| 4C | Capital vs acquisition separation |
| 4D | All verified workbook distribution fixtures (9510 JULY/OCT, 5210, 4680, fleet OCT); negatives; scheme snapshot immutability |
| 4E | FASTag recharge vs toll; EMI without invented P/I; driver compensation/advance journals without expense double-count (B-DRV-03); ADR-037 rate/day rules |
| 4F | Incomplete vs finalized period reporting |
| 4G | Import preview idempotent; identity map required; approve-to-post |

## Workbook golden fixtures (anonymized)

Store expected numeric vectors only (no PII):

- 9510 JULY: base 9102 → remun 1092.24 → residual splits  
- 9510 OCT: base -73886 → signed splits  
- 5210 OCT: 46257 → 5550.84 → 4×10176.54  
- 4680 OCT: 175452 → 21054.24 → 2×77198.88  
- Fleet OCT: -10400 → -1248 → 4×-2288  

## Forbidden in tests

- Committing raw customer xlsx  
- Destructive ops on `transportpro`  
- Marking unrun tests as passed  
