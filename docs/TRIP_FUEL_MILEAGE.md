# Trip Fuel Mileage (Phase 6.3)

Parent **round trip** mileage is calculated once for the whole trip (including loaded and empty segments), not per freight load.

## Distance

- Authoritative: trip `odometer_start` / `odometer_end` → `actual_distance`
- GPS observed distance is separate and **never** replaces odometer
- Negative / inverted odometer sequences rejected

## Methods (no unapproved default)

| Method | Formula | Label |
|--------|---------|-------|
| `tank_balance` | opening + purchases ± transfers − drains − closing | actual |
| `full_tank_to_full_tank` | litres after opening refill through closing refill; boundaries must match trip odometer | actual |
| `purchased_fuel_estimate` | distance / purchased litres | **estimated** |

Unknown tank readings stay unknown (not zero). Zero consumption ≠ unknown. Client preferred method remains **pending**.

## Accounting

Mileage is an operational metric. Consumed litres **do not** create expense journals. Purchased diesel accounting unchanged.

## Example

Opening 125000 → closing 126200 = 1200 km; tank 100 + 250 − 50 = 300 L → **4.000 KM/L**.
