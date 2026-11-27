# Phase 3.1 implementation plan

## 3.1A — Requirements & architecture revision (THIS PHASE)

**Objective:** Gap analysis, architecture, docs, rules, prompts. No feature migrations.

### Done when

- [x] Workbooks analyzed with cell/formula evidence
- [x] Gap analysis + architecture docs published
- [x] Decision register + blockers updated
- [x] Roadmap phases revised (3.1B, 4A–4G…)
- [x] Cursor rules + master prompts updated
- [x] Baseline tests/lint/analyse recorded
- [ ] Human approval to start 3.1B

### Explicitly out of scope

Migrations, ledger code, Excel production import, Super Admin/mobile business UI, Phase 5+.

---

## 3.1B — Master & operational API extensions (NEXT — approval required)

### Goals

1. `trip_loads` + stops; freight bases; server freight calc  
2. Shared expense/diesel scope without duplication  
3. Partner type + vehicle groups + identity map hooks  
4. Contribution preview service (still no journals)  
5. Driver app readiness: compensation types/rates, client expense categories, optional own-load freight (ADR-033), advance settlement capture  
6. Confirmed round-trip model (ADR-034): parent trip + N freight loads; report data contract; Amreli fixture test  
7. OpenAPI 0.5.0 + feature tests + regression of Phase 3  
8. Update ROLE_MATRIX for any new permissions (no distribution finalize yet)  
9. Docs: `DRIVER_APPLICATION_REQUIREMENTS.md`

### Suggested work packages

| WP | Tasks | Exit |
|----|-------|------|
| WP1 | Migrations + models + factories for loads/stops/groups | migrate on testing DB |
| WP2 | Backfill command (testing first) + dual-read services | fixtures prove sum(freight) |
| WP3 | Trip API additive loads; FieldVisibility | feature tests |
| WP4 | Freight quote service | unit + feature |
| WP5 | Partner type + vehicle groups API | tests + tenancy |
| WP6 | Docs/OpenAPI/changelog 0.5.0 | contract review |
| WP7 | Full `composer test|lint|analyse` | green |

### Dependencies / blockers before coding financial posts

Resolve or explicitly defer: DR-A07 (cash expense column), DR-A15 (4680 identity), DR-A19 (B-09), DR-A03 (ownership vs profit).

### Stop

Gate for human approval before Phase 4A.

---

## Phase 4 sequence (after 3.1B)

| Phase | Focus |
|-------|-------|
| 4A | COA, journals, periods, Money BCMath upgrade |
| 4B | Party/pump ledgers, payments, allocations |
| 4C | Capital & acquisition |
| 4D | Distribution engine |
| 4E | Loans, FASTag, driver salary/advances |
| 4F | Month close & financial reports |
| 4G | Excel import & reconciliation |

Then Phase 5 sync → 6 SaaS → 7–8 Super Admin → 9 handoff → mobile prompt 02.
