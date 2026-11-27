# Fuel Measurement Methods

## A. Tank balance

`consumed = opening_tank + eligible_purchases + transfer_in − transfer_out − drain − closing_tank`

Requires `opening_tank_known` and `closing_tank_known`.

## B. Full tank to full tank

Reuses Phase 3 consecutive full-tank logic. Opening refill excluded. Interval must align to trip odometer boundaries or status = `unavailable` (not labeled trip mileage).

## C. Purchased fuel estimate

`estimated_km_per_l = distance / purchased_during_trip`

Always `is_estimated=true`. Never used for low-mileage warnings as verified.

## Statuses

`complete` | `incomplete` | `unavailable` | `estimated` | `invalid`
