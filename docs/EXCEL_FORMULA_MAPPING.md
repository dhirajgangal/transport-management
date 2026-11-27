# Excel formula mapping (Phase 3.1A)

Confidential customer workbooks live under `references/accounting/` (gitignored). This document records **formulas and cached values only** — no phones, GSTIN, or raw partner directories.

Source inspection used `openpyxl` formula + `data_only` cached values. Workbooks were not modified.

## Phase 4D engine verification (synthetic fixtures)

Automated `DistributionEngineTest` reproduces anonymized patterns from cases below (no customer PII):

| Pattern | Fixture amount | Engine result check |
|---------|----------------|---------------------|
| 9510 JULY remun 12% + residual 10/20/20/50 | 9102.00 | remun 1092.24; residual reconciles to 8009.76 |
| Same beneficiary remun+residual | 10000.00 | combined 34% (12% + 25% of 88%) |
| MARCH direct 50/15/15/20 | 2461.00 | 1230.50 / 369.15 / 369.15 / 492.20 |
| OCT negative month | -73886.00 | signed allocations preserved |
| 5210 equal residual /4 | 46257.00 | remun 5550.84; four × 10176.54 |

Rounding: half-up per line; last member absorbs paisa remainder (**provisional** pending DR-A17).

## Reference cases (prompt-verified)

### 1) GJ-14-AT-9510.xlsx — JULY-26

| Cell | Formula / value | Cached | Meaning |
|------|-----------------|--------|---------|
| A1 | label | `GJ-14-AT-9510-જુલાઈ-26` | Vehicle-month title |
| M15 | `=SUM(M3:M14)` | **9102** | Sum of trip contributions |
| J15 | `=(E15-F15-G15-H15)` | **9102** | Alt monthly result check |
| D19 | `=(M15*12/100)` | **1092.24** | Stage-1 remuneration 12% of M15 |
| F19 | `=M15-D19` | **8009.76** | Residual after remun |
| D20 | `=(F19*10/100)` | 800.976 | Residual 10% |
| D21 | `=(F19*20/100)` | 1601.952 | Residual 20% |
| D22 | `=(F19*20/100)` | 1601.952 | Residual 20% |
| D23 | `=(F19*50/100)` | **4004.88** | Residual 50% |
| D24 | `=D19+D20+D21+D22+D23` | **9102** | Totals back to monthly result |

Labels (B19–B23): remuneration beneficiary 12%, then residual partners 10/20/20/50. Same beneficiary can appear in remun + residual (B19 and B20).

### 2) GJ-14-AT-9510.xlsx — OCT-26 (negative month)

| Cell | Formula | Cached |
|------|---------|--------|
| M20 | `=SUM(M3:M19)` | **-73886** |
| D24 | `=(M20*12/100)` | **-8866.32** |
| F24 | `=M20-D24` | **-65019.68** |
| D25 | `=(F24*10/100)` | -6501.968 |
| D26 | `=(F24*20/100)` | -13003.936 |
| D27 | `=(F24*20/100)` | -13003.936 |
| D28 | `=(F24*50/100)` | **-32509.84** |

**Confirmed:** negative allocations are preserved (not floored at zero).

### 3) GJ-14-AT-9510.xlsx — MARCH-26 (historical direct shares)

| Cell | Formula | Cached | Share |
|------|---------|--------|-------|
| D20 | `=M16/2` | 1230.5 | 50% |
| D21 | `=M16*15/100` | 369.15 | 15% |
| D22 | `=M16*15/100` | 369.15 | 15% |
| D23 | `=M16*20/100` | 492.2 | 20% |
| D24 | `=SUM(D20:D23)` | 2461 | 100% |

**Confirmed:** direct percentage allocation without remuneration stage (scheme changed over time).

### 4) 5210.xlsx — OCT-26

| Cell | Formula | Cached |
|------|---------|--------|
| K18 | `=E18-F18-G18-H18-I18` | **46257** |
| D22 | `=(K18*12/100)` | **5550.84** |
| F22 | `=(K18-D22)` | **40706.16** |
| D23:D26 | `=(F22/4)` each | **10176.54** each |

Header row includes dedicated **FASTTAG** column (H).

### 5) GJ-14-AT-4680.xlsx — OCT-26

| Cell | Formula | Cached |
|------|---------|--------|
| K25 | `=E25-F25-G25-H25-I25` | **175452** |
| D35 | `=K25*12/100` | **21054.24** |
| E35 | `=K25-D35` | **154397.76** |
| D36 | `=E35/2` | **77198.88** |
| D37 | `=E35/2` | **77198.88** |

### 6) GJ-14-AT-4680.xlsx — મૂડી રોકાણ

| Cell | Value / formula | Cached | Label |
|------|-----------------|--------|-------|
| D3 | 10000 | 10000 | Diesel |
| D4 | 57000 | 57000 | Other expenses |
| D5 | 1480000 | 1480000 | Purchase price |
| D11 | `=SUM(D3:D10)` | **1547000** | Workbook investment basis |
| B3 | `=D11/2` | **773500** | Capital account A 50% |
| B6 | 773500 | **773500** | Capital account B 50% |
| B11 | `=SUM(B3:B10)` | **1547000** | Capital total |

**Rule:** workbook investment basis ≠ approved accounting asset capitalization (open decision).

### 7) અંજની રોડ વેઝ.xlsx — OCT-26 (vehicle group)

| Cell | Formula | Cached |
|------|---------|--------|
| F52 | `=SUM(F3:F51)` | 778030 freight |
| G52..J52 | column sums | cash exp / diesel / FASTag / other |
| K52 | `=(F52-G52-H52-I52-J52)` | **-10400** |
| E56 | `=(K52*12/100)` | **-1248** |
| G56 | `=(K52-E56)` | **-9152** |
| E57:E60 | `=(G56/4)` | **-2288** each |
| E61 | `=SUM(E56:E60)` | **-10400** |

## Multi-load trip contribution patterns

### 9510 JULY-26

| Cell | Formula | Notes |
|------|---------|-------|
| M3 | `=(E3+E4-F3-G3-H3-H4)` | Two freight rows; shared cash/diesel/other on parent row |
| M5 | `=E5+E6-F5-G5-H5-H6` | Same pattern for next round |

Freight E3=22301 + E4=9100; cash expense only on first load row (F3=4100).

### Fleet sheet OCT-26

Consecutive rows share trip sequence number on first row only; second row has route + freight + material, with diesel/cash expense blank (shared with parent load group).

## Monthly worksheet column map (vehicle books)

Typical columns (9510 JULY-26 row 2):

| Col | Header (Gujarati) | System concept |
|-----|-------------------|----------------|
| A | ક્રમ | Trip sequence within month |
| B | ઉપડ્યા તારીખ | Departure / operational start date |
| C | પરત તારીખ | Return / completion date |
| D | ક્યાંથી ક્યાં? | Route / stops text |
| E | કુલ ભાડું | Freight (may be multi-row) |
| F | સિલક સાથેનો ખર્ચ | Trip cash / advance expense (meaning TBD — decision) |
| G | ડીઝલ | Diesel amount |
| H / I | અન્ય ખર્ચ / FASTTAG | Other / FASTag (layout varies by vehicle) |
| J/K/L/M | party, payment mode, material, trip contribution | Receivable + contribution |

## Loan sheet (9510 LOAN)

- Title: loan EMI log (HDFC).
- Columns: seq, date, installment amount (e.g. 25791), remark.
- **No principal / interest / outstanding columns observed** — do not invent breakdown.

## Master share workbook

`ANJANI SOFTWARE APPLICATION (1).xlsx` → `SHARE PERCENTAGE` / `CAPITAL` / `DRIVER DETAIL`:

- Per-vehicle partner percentage matrix (different mixes per registration).
- Per-vehicle capital amounts per partner.
- Driver salary baselines.
- Registration **GJ 14 Z 4680** appears in master; operational workbook file is **GJ-14-AT-4680** → identity reconciliation blocker (see `BLOCKERS.md`).
