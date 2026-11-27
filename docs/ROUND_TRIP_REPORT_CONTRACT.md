# Round-trip Excel / report data contract (ADR-034)

Status: **Prepared in Phase 3.1B** via `RoundTripReportBuilder` and `GET /api/v1/trips/{id}/round-trip-report`.  
Binary Excel export: **Phase 4F+** (not implemented here).

## Purpose

Grouped monthly vehicle reports must show each freight movement on its own row while counting shared trip expenses and diesel **once** per parent round trip.

## Payload shape (`round_trip_report`)

| Section | Contents |
|---------|----------|
| `parent_trip` | trip number, vehicle, driver, status, dates, parent origin/destination |
| `freight_movements[]` | sequence, origin, destination, party, material, weight, freight (null if missing), empty-travel flag, payment, load dates, notes |
| `shared_expenses[]` | amount, category, optional `trip_load_id` (traceability), `counted_once_in_trip_total=true` |
| `shared_diesel[]` | amount, litres, optional load ref, counted once |
| `totals` | freight entry count, known freight subtotal, total freight, missing freight count, actual expenses, diesel, total expense, advances (excluded), contribution, `profitability_complete` |
| `excel_layout_notes` | layout rules for the future exporter |

## Aggregation rules

1. One parent trip → many freight rows.  
2. Shared expenses/diesel appear once under the parent — never multiply by load count.  
3. Monthly vehicle report may contain many parent trips; sum **parent totals**, not duplicated row copies.  
4. Advances (સિલક) listed separately; do not reduce contribution automatically.  
5. If any non-empty load freight is missing → `profitability_complete=false`; still show `known_freight_subtotal`.

## Illustrative fixture (tests only)

Amreli→Ankleshwar 15,000 + Ankleshwar→Ahmedabad 8,000 + Ahmedabad→Deesa 12,000 + Deesa→Amreli 18,000 = **53,000** freight; shared expenses **28,200**; provisional contribution **24,800**. Not customer data.
