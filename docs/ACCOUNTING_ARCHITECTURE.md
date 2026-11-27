# Accounting & operational architecture (Phase 3.1A — proposed)

**Status:** Phases **4A–4D** implemented for foundation, ledgers, capital, and distribution **calculation**. Distribution journal posting, loans/FASTag/payroll journals, and month close remain later phases.  
**Preserve:** ADR-016..021, Phases 0–3.1B operational history, tenant fail-closed security.

## Principles

1. Laravel is the sole financial authority.
2. Single posting pipeline → journals (double-entry) as system of record; subledgers are projections/helpers, not alternate truths.
3. DECIMAL + decimal-safe math (upgrade `Money` off float before Phase 4A gate).
4. Amounts in API as strings.
5. Posted docs immutable; corrections via reversal/adjustment.
6. Never invent missing principal/interest/tax/statutory rules.
7. Configuration-driven distribution — no hardcoded % / vehicle / partner names.
8. Drivers / Super Admin: no tenant financials by default.

## Operational model (multi-load)

```
Trip (parent round)
  ├── TripStop[] (ordered loading/unloading)
  ├── TripLoad[] (party, material, qty, freight basis, freight amount, receivable)
  ├── DieselEntry[] (allocation_scope trip|load)
  ├── TripExpense[] (allocation_scope trip|load)
  └── TripAdvance[] (existing)
```

### Trip contribution (workbook-aligned, configurable)

```
contribution = Σ load_freight
             − shared_trip_cash_expense   # semantics CA
             − allocated_diesel
             − allocated_other
             − allocated_fastag_toll      # not recharge
```

Cross-month: operational dates on trip/loads; **accounting period assignment** is a separate CA (departure vs completion vs hybrid).

### Migration from single-load (safe path)

1. Add `trip_loads` nullable FKs; keep `trips.party_id` / `freight_amount`.
2. Backfill: one load per trip copying party + freight + material fields; mark `legacy_single_load=true`.
3. API: `freight_amount` remains sum of loads (server-maintained) for compatibility.
4. New clients send `loads[]`; legacy clients still PATCH trip freight → updates single legacy load.
5. Accounting income posts **only from loads** (or only from trip if no loads feature flag) — never both.
6. Shared expenses remain trip-scoped; allocation to loads for contribution reports is analytical, not duplicated P&L posts.

**B-09:** Overlapping **parent** trips ≠ multi-load. Multi-load is children of one trip. Overlap policy remains open.

## Partner & vehicle group model

```
Partner (type: individual | organization | joint_account)
VehiclePartner (ownership | profit_share) — existing, keep separate from schemes
VehicleGroup + VehicleGroupMember (effective_from/to)
PartnerCapitalAccount + CapitalTransaction
DistributionScheme (subject: vehicle | vehicle_group)
```

Rules:

- Ownership, capital, and profit-sharing configuration are separate dimensions.
- Do not infer partner identity from similar names.
- Org partners cannot create cross-tenant access; membership stays company-scoped.
- A period’s distributable result for a vehicle must not also be distributed via its group for the same economic result (exclusivity or consolidation mode — CA).

## Distribution engine

Generic, configuration-driven:

1. **Input measure** (workbook distributable result, accounting profit, etc. — selected by scheme).
2. **Stages** (ordered): e.g. `percent_of_base`, `fixed_amount`, `equal_split_of_remainder`, `percent_of_remainder`.
3. **Beneficiaries** per stage (partner or joint account); same partner may appear in multiple stages.
4. **Signed** results; negatives preserved.
5. **Effective dating**; draft → active; activating snapshots definition.
6. **Run**: compute lines with deterministic rounding policy (CA for remainder paisa).
7. **Finalize**: immutable lines + journal posts (if configured); reversal creates offsetting run.

Verified scheme shapes:

| Pattern | Example |
|---------|---------|
| Direct % | 50/15/15/20 on base |
| Remun % then residual % | 12% then 10/20/20/50 of remainder |
| Remun % then equal residual | 12% then `/4` or `/2` |

## Accounting foundation

### Chart of accounts (tenant)

Minimal system accounts seeded per company (cash, bank, AR control, AP pumps, fuel expense, freight revenue, FASTag wallet, capital, loans, salary, etc.) — extensible.

### Journals

- `journal_entries`: date, period_id, source_type/source_id, memo, status draft|posted|reversed
- `journal_lines`: account_id, debit, credit, partner/party/vehicle dims optional
- Balance constraint debit=credit; row locks on post

### Subledgers / documents

- Party invoices/receivables from loads; receipts + allocation lines
- Pump invoices from diesel credit; pump payments
- Capital transactions
- Loan accounts + installment payments (P/I split only when known)
- FASTag wallet recharge vs toll expense
- Salary accruals vs payments; advances distinct

### Periods

`accounting_periods` year-month (or custom range): open → soft_close → locked. Locked blocks mutating financial writes including sync.

## Reporting layer

Separate measures (do not conflate):

1. Trip contribution  
2. Vehicle accounting profit  
3. Group accounting profit  
4. Workbook-style distributable result  
5. Cash flow  
6. Partner remuneration  
7. Residual allocation  
8. Partner capital balance  
9. Partner current account  
10. Distribution reports  

Incomplete periods flagged `draft/incomplete` vs `finalized`.

## Security

- Permissions: extend registry for ledgers, payments, capital, distribution, period.lock, import.approve
- Office staff: collections yes; distribution finalize no (align ROLE_MATRIX)
- Platform: no default tenant books
- Audit every financial post/reverse/unlock/import approve
