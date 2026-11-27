# Monthly profit report (Phase 4F)

Derives vehicle / group / company P&L from **posted journals** (BCMath).

## Distinctions (never interchangeable)

- Operational trip contribution (ADR-034 round-trip builder)
- Recognized freight income (GL 4000)
- Unrecognized / missing freight (shown separately; not confirmed zero)
- Accounting profit/loss
- Cash flow
- Workbook-style distributable basis / distribution snapshots (non-posting)

## Endpoints

- `GET /api/v1/reports/monthly-vehicle-profit?period_code=&vehicle_id=`
- `GET /api/v1/reports/monthly-group-profit?period_code=&vehicle_group_id=`
- `GET /api/v1/reports/monthly-company-profit?period_code=`

## Exclusions from operating expense

Driver advances, capital movements, loan principal, FASTag recharge.
