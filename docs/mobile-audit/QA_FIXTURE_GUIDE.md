# QA fixture guide — TransportPro QA Logistics

The company lives only in `transportpro_testing`. The seeder is `backend/database/seeders/QaLogisticsSeeder.php`. It throws unless the Laravel environment is `local` or `testing` and the connected database name is `transportpro_testing`. If company code `QA_LOGISTICS` already exists, it prints `QA_LOGISTICS already present` and writes nothing.

Do not point this seeder at `transportpro`. Do not run PHPUnit `RefreshDatabase` suites against `transportpro_testing` while the emulator is using these rows. The seeder does not print the password or a token.

## Command

From `backend/`, with the testing database selected for that process only:

```text
DB_DATABASE=transportpro_testing php artisan db:seed --class=Database\\Seeders\\QaLogisticsSeeder --no-interaction
```

The password is `DEMO_SEED_PASSWORD` from `backend/.env`, hashed by the seeder. Do not copy that value into the app, a fixture committed for the client, or a log.

## Accounts

| Role | Email | Mobile | Locale |
|------|-------|--------|--------|
| Owner | qa.owner@transportpro.test | 9000001101 | en |
| Office staff | qa.staff@transportpro.test | 9000001102 | en |
| Driver | qa.driver@transportpro.test | 9000001103 | en |

One company, code `QA_LOGISTICS`, name TransportPro QA Logistics, timezone `Asia/Kolkata`.

## What the first run creates

Counts are the seeder targets. The emulator confirmed the owner home total of 5 vehicles, a trip list of 10 (QA-T01 through QA-T10), six driver names, and three diesel lines.

- 2 vehicle types, 5 vehicles, 6 drivers, 5 parties, 3 fuel pumps, 3 partners
- 3 locations, 1 route named Ahmedabad to Rajkot, 2 materials
- 3 fuel-pump rates through `FuelPumpRateService`
- 10 trips across draft, assigned, in progress, completed, verified, and cancelled. One trip has a second load
- 3 diesel entries, 2 trip expenses, 2 trip advances
- 1 FASTag account through `FastagAccountService` (opening not posted)
- 1 vehicle loan through `VehicleLoanService` with no disbursement
- 1 cash-credit facility through `CashCreditFacilityService` with no drawdown
- 1 payment account when ledger code 1010 exists
- 1 vehicle insurance document expiring in 20 days, attached to a private local path

Chart of accounts and the default expense categories are seeded with the existing services. No journal is posted for the loan, the facility, or the unposted FASTag opening. No blocked accounting policy is enabled.

`SubscriptionLifecycleService::startTrial` runs only when a current trial-enabled plan version exists. None did, so this company has no subscription row. That was left as-is.

The driver login is a membership. It is not assigned as `trip.driver_id` on the ten trips. A driver session therefore does not see those trips as “own” trips.
