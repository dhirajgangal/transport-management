# Correction A1.2 — navigation and touch

27 November 2026. A1.1 stays accepted. A-SEC-01 stays **VERIFIED**. Correction A2 was not started.

Status: **at the human approval gate.** Native taps were made on emulator `emulator-5554` (AVD `Medium_Phone`) in Expo Go 58.0.6. The API at `http://127.0.0.1:8001/api/v1/health` reported database `transportpro_testing`. Port 8000 was left running and was not used for fixtures. `transportpro` was not modified. Maestro is not installed. Java was not used. Screenshots: `docs/mobile-audit/evidence/a1-2-navigation/`. Row-by-row results: `NATIVE_NAVIGATION_MATRIX.md`.

## Root cause

Expo Router treats `Tabs.Screen` `href: null` as a hidden tab. `useVisibleTabsWithRedirect` then replaces a focused hidden tab with the first visible tab, Home. The press handler did run. Vehicles, Trips, Accounts, and More stayed open because they are visible tabs. Drivers, Diesel, Expenses, Parties, Fuel pumps, Partners, masters, and Finance were declared with `href: null`, so the router sent the user back to the previous visible tab.

A second, separate fault was the profile Log out bar. A flex footer did not shrink the scroll view, so the button was painted over the lower rows. Tapping Locations opened the logout confirmation. The scroll view now keeps a bottom margin equal to the measured bar. The last row, Subscription, sits fully above Log out and above the tab bar (`33-profile-top.png` is the scrolled end; `39-profile-scrolled-top.png` is the top). A row that sits on the fold is still clipped until it is scrolled clear. After that change, Locations, Routes, Materials, and Document expiry opened from the visible row.

Subscription did not cause the bounce. Shree Transport and TransportPro QA Logistics both have no `saas_subscriptions` row, because the testing database has no current trial plan. Vehicles and trips still opened. The subscription screen says no subscription row was found (`50-subscription.png`). Expired and missing-feature cases were **NOT_EXECUTED**. No customer subscription was changed.

The statement-screen `getSnapshot should be cached` warning was not present in the last 400 Logcat lines during this pass. `StatementScreen` still uses `fetchQuery`. TEST-06 stays open. React, React Native, Expo, and TanStack Query were not downgraded.

## What changed

| File | Change |
|------|--------|
| `mobile/src/navigation/shell.ts` | `screensBeyondTabBar` and `reachableTabOptions()` with no `href` |
| `mobile/app/(app)/_layout.tsx` | Those screens stay declared and are omitted from the role tab bar |
| `mobile/src/features/profile/ProfileScreen.tsx` | Owner-only Finance row. Subtitle states it is not in this version |
| `mobile/src/i18n/resources.ts` | `profile.finance` in English, Hindi, and Gujarati |
| `mobile/src/components/AppScreen.tsx` | Pinned footer measured, scroll margin keeps the last row above it |
| `mobile/tests/navigation.test.ts` | The declared screens are not given `href`, and driver modules stay limited |
| `backend/database/seeders/QaLogisticsSeeder.php` | Idempotent QA company on `transportpro_testing` only |

No permission check was removed. No endpoint was invented. No accounting policy was changed. Offline writes stay disabled.

## Thirteen destinations

All thirteen opened from a visible control for the Gujarati owner on Shree Transport. The QA owner then opened Drivers (six named people), Trips (10, including QA-T10), Parties, and Diesel (three credit lines, 50.000 L, ₹4,500.00). Finance for an owner shows “Not in this version” and does not pretend to be a ledger. The same finance path for the QA driver shows the Hindi permission denial and no amount (`57-driver-finance-link.png`).

Details, permissions, and screenshot names are in `NATIVE_NAVIGATION_MATRIX.md`.

## Roles

| Role | Result |
|------|--------|
| Owner | Quick entry and profile rows open. Home showed 5 vehicles and 3 running trips for QA Logistics. Income stays “—”. |
| Office staff | Home shows Drivers, Trips, Diesel, Expenses, Parties, Fuel, and the Accounts tab (`51-staff-home.png`). Each staff tile was not tapped again after the owner pass. |
| Driver | Home, Trips, and More only. Quick entry is Trips, Diesel, and Expenses. No Parties tile and no Accounts tab (`52-driver-home.png`). Diesel opened. Finance deep link is permission denied. |

The QA driver user is not linked to one of the six driver records, so Today’s work says no trips were returned. The diesel list still showed the company’s three entries. That scope is not part of this navigation fix and was not changed.

## Language and theme

English owner home, Gujarati owner navigation, and the Hindi language screen were captured. Hindi is selected on `56-hindi-after.png` (title `भाषा चुनें`, button `जारी रखें`). The driver denial screen is Hindi. Dark appearance is `49-dark-appearance.png`, with Dark checked. `System`, `Light`, `Dark`, and “Choose your language” stay English. That is an existing copy gap, not a new translation pass.

## Design differences for Audit B

Compared with `TransportPro_Mobile_UI_V2_1/screens/shared/light/profile.png` and the dark pair. Not a baseline. Not approved.

- The kit profile is a short card and a logout button with empty space above the tab bar. The app profile is a long operations menu, so Log out is a pinned bar.
- The kit tab bar is Home, Notifications, Profile. The app bar is Home, Vehicles, Trips, Accounts, More.
- Expo Go draws a settings control on every screen.
- A long company name is clipped on the home header (`TransportPro QA Logistics • Novemb…`).
- A row at the profile fold is still cut by the logout bar until the user scrolls.
- Finance is an explanation, not a finance home from the kit.

## Automated checks

From `mobile/`, 27 November 2026:

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` | Passed |
| `npx eslint . --max-warnings 0` | Passed |
| `npx jest --ci --watchman=false` | 9 suites, 72 passed |
| `npx expo-doctor` | 20/20 passed when the Expo API was reachable |

`tests/navigation.test.ts` does not prove a native tap. The emulator rows are the navigation evidence. PHPUnit was not run. `RefreshDatabase` would wipe `transportpro_testing` while the emulator fixtures are in use.

## Still open

- TEST-06. Mounted React Native component tests, including the old `getSnapshot` statement failure.
- Expired subscription and a missing feature entitlement. No plan version exists to attach.
- Staff taps of each tile were not repeated.
- QA list data was not re-opened for Routes, Materials, Locations, Partners, or Document expiry. Those screens opened on Shree Transport, which had empty lists except expense categories.
- Which tab is highlighted while a hidden route is focused was not scored. Home remains tappable and returns to the dashboard.
- Driver diesel rows are not limited to one assigned driver in this fixture.
- SQLCipher, offline writes, GPS, and live payments stay out of scope.

## A2

Not started. A2 remains mutation safety and still needs an explicit instruction after this gate.
