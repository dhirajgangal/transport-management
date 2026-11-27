# Native navigation matrix — Correction A1.2

Emulator `emulator-5554`, Expo Go 58.0.6, 27 November 2026. Each row was opened by tapping the visible control, except the driver finance row, which was opened with the route after the driver home had no finance item. The URL was not read from the JavaScript router. “Actual route” is the screen that appeared. Screenshots are under `docs/mobile-audit/evidence/a1-2-navigation/`.

Helper tests in `mobile/tests/navigation.test.ts` are not this matrix.

| Control | Expected route | Actual screen | Permission | Root cause | Correction | Evidence | Result |
|---------|----------------|---------------|------------|------------|------------|----------|--------|
| Home tile Drivers | `/(app)/drivers` | Drivers / Driver master. QA list shows six people. | Owner and staff. Not a driver tile. | `href: null` sent focus back to Home | Declared without `href` | `02-drivers.png`, `44-qa-drivers.png` | **PASS** |
| Home tile Diesel | `/(app)/diesel` | Diesel. QA shows 3 and ₹4,500.00 credit lines. | Diesel manage, or own for a driver | Same hidden-tab redirect | Same | `03-diesel.png`, `47-qa-diesel.png`, `53-driver-diesel.png` | **PASS** |
| Home tile Expenses | `/(app)/expenses` | Expenses, empty on Shree Transport | Expense manage, or own for a driver | Same | Same | `04-expenses.png` | **PASS** |
| Home tile Parties | `/(app)/parties` | Parties / Party master | Owner and staff | Same | Same | `05-parties.png`, `46-qa-parties.png` | **PASS** |
| Home tile Fuel pumps | `/(app)/fuel` | Fuel pumps / Fuel pump master | Owner and staff | Same | Same | `06-fuel.png` | **PASS** |
| Profile Partners | `/(app)/partners` | Partners | Owner and staff | Same | Same | `09-partners.png` | **PASS** |
| Profile Vehicle types | `/(app)/masters/vehicle-types` | Vehicle types | Owner and staff | Same | Same | `10-vehicle-types.png` | **PASS** |
| Profile Expense categories | `/(app)/masters/expense-categories` | Expense categories, with saved category names | Owner and staff | Same | Same | `11-expense-categories.png` | **PASS** |
| Profile Locations | `/(app)/masters/locations` | Locations | Owner and staff | Hidden tab, then the logout bar covered the row | Route declaration, then scroll margin | `12-locations.png` is the logout dialog before the fix. `41-locations.png` is after | **PASS** after the footer fix |
| Profile Routes | `/(app)/masters/routes` | Routes | Owner and staff | Same as Locations | Same | `42-routes.png` | **PASS** |
| Profile Materials | `/(app)/masters/materials` | Materials | Owner and staff | Same as Locations | Same | `37-materials.png` | **PASS** |
| Profile Document expiry | `/(app)/masters/expirations` | Document expiry, empty state | Signed-in member, API scope | Same as Locations | Same | `38-documents.png` | **PASS** |
| Profile Finance, owner | `/(app)/finance` | “Not in this version”, with the explanation | Owner only | No menu row, and the route was hidden | Owner row plus reachable route. Still not a ledger | `40-finance.png` | **PASS** as an explained unavailable screen |
| Finance route, driver | `/(app)/finance` | Hindi “Permission not available”. No amount. Tabs are Home, Trips, More | Denied for a driver | Authorization, not a missed tap | Unchanged guard | `57-driver-finance-link.png` | **PASS** as a restriction |
| No subscription | Subscription screen | “No subscription row was found.” Modules still opened | Display only | Testing DB has no current trial plan | None. No customer plan was created | `50-subscription.png` | **PASS** as an entitlement gap |
| Expired subscription | — | — | — | No plan to expire | Not invented | — | **NOT_EXECUTED** |
| Missing feature entitlement | — | — | — | No entitlement rows | Not invented | — | **NOT_EXECUTED** |
| Staff, each tile | Same routes as the owner | Staff home shows the owner quick-entry set and Accounts | Office staff | — | — | `51-staff-home.png` | Tile visibility **PASS**. Individual staff taps **NOT_EXECUTED** |
| Highlighted tab on a hidden route | The bar should match the destination | Bar stays visible. Home returns to the dashboard. The highlighted item was not scored | — | Hidden screens are tabs that are filtered out of the bar | Not changed in this batch | — | **NOT_EXECUTED** |

Repeat: Drivers was opened a second time from Home in the Gujarati pass and the master title appeared again.

Back: master screens show a back control. The Home tab returned to the dashboard between destinations in the first walk (`walk-owner-gu.json`, `return_home` true).
