# Mobile testing

## Correction A1.2 navigation (27 November 2026)

Expo Go 58.0.6 on `emulator-5554` against `transportpro_testing` at `http://10.0.2.2:8001/api/v1`. Health on port 8001 reported that database. Port 8000 was not used. Maestro was not installed.

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` | Passed |
| `npx eslint . --max-warnings 0` | Passed |
| `npx jest --ci --watchman=false` | 9 suites, 72 passed |
| `npx expo-doctor` | 20/20 passed |

The Jest file `tests/navigation.test.ts` checks that module screens are not given `href: null` and that a driver module list excludes parties, fuel, and accounts. It does not prove the emulator taps. Those rows are in `docs/mobile-audit/NATIVE_NAVIGATION_MATRIX.md`. Screenshots: `docs/mobile-audit/evidence/a1-2-navigation/`.

## Correction A1 native gate (27 November 2026)

Expo Go 58.0.6 on emulator `Medium_Phone` (`emulator-5554`) against `transportpro_testing` at `http://10.0.2.2:8001/api/v1`. `transportpro` was not used for fixtures and was not wiped. Maestro was not installed. Evidence and PASS / NOT_EXECUTED rows are in `docs/mobile-audit/CORRECTION_A1_NATIVE_VERIFICATION.md`. Screenshots are in `docs/mobile-audit/evidence/a1-native/`.

Jest the same day: 7 suites, 62 passed. That suite does not replace the emulator rows.

## Phase 2 commands on 2026-11-26

## Phase 2 commands on 2026-11-26

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed |
| `npx eslint . --max-warnings 0` in `mobile/` | Passed |
| `npx jest --ci tests/masters.test.ts tests/shell.test.ts tests/foundation.test.ts` | 23 passed |
| `npx expo-doctor` | 20/20 passed |
| Existing master feature tests on `transportpro_testing` | 15 passed, 67 assertions. Full suite not re-run. No backend file changed. |

The Jest file covers list query building, pagination meta, decimal strings, the active partnership total of `100.00`, offline mutations that are not queued, driver access to parties and partners, stripping of restricted money fields, and 403/422 responses that do not end the session. English, Hindi, and Gujarati translation keys match.

No backend file changed, so the full Laravel suite was not re-run. `VehicleMasterTest`, `MasterDataTest`, and `VehicleGroupAndPartnershipTest` passed on `transportpro_testing`: **15 tests, 67 assertions**. `transportpro` was not wiped.

Maestro `mobile/.maestro/login.yaml` was not executed.

## Native checklist

Reload Expo Go after `npx expo start --go --lan --clear`. The API is `php artisan serve --host=0.0.0.0 --port=8000`. Confirm each item on the physical Android device in light and dark, and in English, Hindi, and Gujarati where the copy changes.

1. Owner dashboard: the income card's right radius, gradient, and chart icon are fully visible. The last footer line scrolls clear of the tab bar. The greeting does not cover the truck shortcut. Income, preliminary result, and outstanding stay `—` unless a later API provides them. Vehicle total and running trips match the API, including zero.
2. Vehicles: search, pull to refresh, empty state, active filter, open a real vehicle, add, edit, archive confirmation, restore. A duplicate registration shows the server message and stays signed in.
3. Vehicle detail: odometer matches the API. Mileage is unavailable. Assign and unassign a driver. Assignment history lists real rows. Partnership save rejects an active set that is not `100.00`, and ownership is not mixed with profit sharing. Loan and FASTag do not open.
4. Documents: upload a JPG or PDF, see the expiry, download through the authorized route. Confirm the file is not in the SQLite database.
5. Drivers: list, add salaried and daily-rate drivers without overwriting the company rate, open rate history, create a login only when a password is entered once.
6. Parties, pumps, and partners: list, create, edit, archive. Pump rate history uses an effective date. Partner text says a partner record is not an owner login. Drivers cannot open parties or partners.
7. More: vehicle types, expense categories, locations, routes, materials, and expirations load from the API. Expense and diesel tabs still say the transaction list is not loaded.
8. Turn the network off and confirm a save shows the offline message and does not queue the change.
9. A 422 validation error and a 403 stay on the screen. They do not return to login.

Do not mark a row passed until that device check is done.

## Phase 3 commands on 2026-11-26

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed |
| `npx eslint . --max-warnings 0` in `mobile/` | Passed |
| `npx jest --ci` in `mobile/` | 33 passed |
| `npx expo-doctor` | 20/20 passed |
| `php artisan test --compact` in `backend/` | 258 passed, 1857 assertions on `transportpro_testing` |
| `adb devices` | No device attached |

Jest covers lifecycle actions, both-or-neither assignment, the operations pagination total, no invented search parameter, load order, shared-cost counting, driver freight stripping, compensation request dates without a local 900 or 1400 amount, separate mileage methods, advance versus expense, offline refusal, idempotency uuid handling, and attachment cache names.

## Phase 3 device checklist

Reload Expo Go after `npx expo start --go --lan --clear`. The API is `php artisan serve --host=0.0.0.0 --port=8000`. Use a synthetic trip. Do not edit Maruti Logistics records for this check.

1. Owner trip list: status filters, pull to refresh, load more, and the count matches the API total. No sample TRP-001. Create a draft, then add a second ordered load on the same trip.
2. Assign a vehicle and driver. Start is rejected by the server when that pair already has a conflicting active trip. The message stays on the screen.
3. Start with an odometer, complete with a higher end odometer, and verify as the owner. A driver login cannot verify and cannot see freight, profit, or the advance settlement figures.
4. Diesel: leave the rate blank, save, and confirm the returned rate and amount. A second tap while the request is in flight does not send a second save. The bill opens through the authorized download, not a public URL.
5. Expense: pick a category from the dropdown, enter an amount as text, and confirm the row says it is counted once. Turn the network off and confirm the save is refused and not queued.
6. Compensation quote: send a Monday-through-Wednesday date pair and read the days and amount from the response. Do not expect the app to calculate 900 or 1400 locally.
7. Advances: an owner sees initial and additional advances and the settlement strings from the API. A driver does not see those figures.
8. Mileage: open tank balance, full tank, and purchased estimate separately. They are not added together.
9. Log out and sign in as a different user. A previously downloaded attachment file is not still in the cache.
10. Light, dark, and system themes, and English, Hindi, and Gujarati, still apply. The bottom navigation is unchanged.

Do not mark a Phase 3 row passed until that device check is done. Phase 2 rows above are still unchecked.

## Phase 4 commands on 2026-11-27

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed |
| `npx eslint . --max-warnings 0` in `mobile/` | Passed |
| `npx jest --ci` in `mobile/` | 41 passed, 5 suites |
| `npx expo-doctor` | 20/20 passed |
| `php artisan test --compact` in `backend/` | 258 passed, 1857 assertions on `transportpro_testing` before the import-order fix. `DriverPermissionsAndProfitTest` then passed 4 tests, 19 assertions |
| `php vendor/bin/pint --test` | Passed |
| `php vendor/bin/phpstan analyse --memory-limit=1G` | Passed, 0 errors |
| `adb devices` | Not rechecked in this pass. The previous check had no device. No native screenshot |

## Phase 4 device checklist

Reload Expo Go with `npx expo start --go --lan --clear`. Serve the API with `php artisan serve --host=0.0.0.0 --port=8000`. Use a synthetic company. Do not edit Maruti Logistics records.

1. Owner Accounts tab shows recognised receivables, payables, and unallocated counts from the API. Income and preliminary profit stay unavailable.
2. Party and pump statements show debit and credit. Date filters are sent as `from` and `to`.
3. A receipt or pump payment asks for confirmation. A retry of the same attempt keeps the same idempotency key until success. Offline refuses the save.
4. Allocation is sent only when both the document id and the amount are filled.
5. A loan is saved with `terms_complete` false. Principal and interest are not estimated.
6. Cash credit, capital, and fixed-expense notes state the blocked posting. Distribution, shared interest, and annual posting are not submitted.
7. FASTag recharge and toll are separate forms. Statement import accepts CSV or XLSX and does not post automatically. Live bank sync is not called.
8. A driver login has no Accounts tab and cannot open party or pump ledgers.
9. Light, dark, system, and English, Hindi, and Gujarati still apply. Long forms scroll above the keyboard. Bottom navigation and safe areas stay in place.

Do not mark a Phase 4 row passed until that device check is done.

## Phase 4.1 and Phase 5

EMI, salary payment, cash-credit drawdown, principal repayment, facility interest, aggregate toll, and FASTag refund are online forms. Reconciliation suggest does not set `create_journal`. Approve sends `create_journal: false`.

Sync protocol tests cover dependency order, replay of the same operation uuid, cursor commit, financial conflict review, driver field stripping, and encryption refusal. They do not open a SQLCipher database. No device ran the airplane-mode checklist. Do not mark that checklist passed.

