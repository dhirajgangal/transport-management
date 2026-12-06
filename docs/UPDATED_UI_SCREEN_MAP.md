# Updated UI screen map (Phase 3.1A — planning)

> **Superseded for Phase 4E–6.3 modules by UI Kit V2.2 handoff:** see `docs/MOBILE_SCREEN_INVENTORY_V2_2.md`, `docs/SUPER_ADMIN_SCREEN_INVENTORY_V2_2.md` and `docs/SCREEN_API_MAPPING_V2_2.md` (per-screen endpoints and IDs). This file is kept as historical planning context.

Existing design kits remain read-only. New screens are **future** requirements once APIs exist. Visual tokens unchanged.

## Mobile (prompt 02) — additional / extended screens

| Screen | Roles | API dependency | Notes |
|--------|-------|----------------|-------|
| Trip detail — multi-load | Owner, Staff, Driver* | 3.1B loads | *Driver: no freight/party balances |
| Load form (freight basis) | Owner, Staff | 3.1B | Server calc display |
| Trip stops editor | Owner, Staff | 3.1B | |
| Party receipt + allocation | Owner, Staff | 4B | |
| Pump payment | Owner, Staff | 4B | |
| Vehicle group list/detail | Owner, Staff | 3.1B/4 | |
| Partner capital | Owner | 4C | |
| Distribution scheme editor | Owner | 4D | |
| Distribution run / approve | Owner | 4D | Staff N |
| Month close / reopen | Owner | 4F | |
| Financial reports hub | Owner; Staff limited | 4F | 10 measures |
| FASTag wallet / multi-account | Owner, Staff | 4E + 6.2A | Manual entry; shared vs individual; no driver bank config |
| FASTag aggregate toll entry | Owner, Staff | 6.2A | Trip/daily; plaza optional |
| Optional FASTag provider connect | Owner | 6.2A/6.2B | Synthetic sync available; live banks later (6.2C) |
| FASTag statement upload / column map | Owner, Staff | 6.2B | XLSX/CSV; generic profiles; no auto journals |
| FASTag reconciliation / differences | Owner | 6.2B | Match individual/aggregate; approve without double expense |
| FASTag sync history | Owner | 6.2B | Sync runs; staging only |
| Trip completion tank readings | Owner, Driver | 6.3 | Optional; method selection; no fabricated mileage |
| Trip mileage result | Owner, Staff, Driver(own) | 6.3 | Actual vs estimated labels |
| Vehicle mileage settings / warnings | Owner | 6.3 | Expected KM/L; low threshold |
| Vehicle/monthly mileage reports | Owner, Staff | 6.3 | Weighted; actual≠estimated |
| Loan / EMI log | Owner | 4E | |
| Driver salary / advances | Owner; Staff limited; Driver own, as currently enforced | 4E | Visibility decided (ADR-071) |
| Excel import preview/approve | Owner | 4G | |
| Identity reconciliation queue | Owner | 4G / 3.1B | Z vs AT etc. |

## Super Admin — unchanged principle

No tenant financial screens by default. Import/support break-glass remains audited/time-limited if ever added (Phase 6+ policy).

## Driver application screens (prompt 02 — after API gates)

| Screen | Notes |
|--------|-------|
| Driver dashboard | Assigned vehicle + open trips |
| Driver profile / compensation type | salaried vs daily-rate; no company profit |
| Start round trip | One parent trip; auto driver + assigned vehicle |
| Add freight entries | Multiple loads on active parent (not new trips) |
| Multiple stop entry | Multi-stop |
| Repeated expense entry | Same category many times; receipt optional; trip-scoped |
| Diesel purchase entry | Shared on parent trip |
| Daily compensation entry | Days × configured rate (defaults 900/1400); **no 7-day max**; show days, rate, amount |
| Greasing / travel fare | GU ગ્રીસ ફોડાય; ticket_fare = home-to-truck travel |
| Driver advance summary | સિલક settlement preview (no journals) |
| Complete parent round trip | Lifecycle complete — not per-load |
| Offline pending + sync status | Phase 5 |

## Explicit non-goals for Driver

Trip-level freight aggregates, profit, distribution, party/pump balances, other vehicles, capital — **N** (API enforced). Optional **own-load** freight input/echo allowed (ADR-033).
