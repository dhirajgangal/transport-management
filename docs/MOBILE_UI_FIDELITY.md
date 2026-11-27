# Mobile UI fidelity — Phase 1

No native screenshot was captured. Android `adb` reported no device, and no AVD is installed. These rows are not approved baselines. V2.2 PNGs are still missing. A full-screen PNG is not used as a screen background.

| Screen | Reference | Status | Notes |
|--------|-----------|--------|-------|
| Login | `TransportPro_Mobile_UI_V2_1/screens/shared/light/login.png` | PARTIAL | Header now matches the kit: back control, title and subtitle, 42px truck mark. Fields sit in one card with soft fills. Forgot password is a soft row and does not start a reset. The primary button has a trailing chevron. Copy follows the active language, so an English device does not show the Gujarati strings in the PNG. The back control stays visible to match the kit and navigates only when history exists. |
| Welcome / splash | `screens/shared` welcome | PENDING_NATIVE | Brand and Gujarati subtitle. No start action that skips login. |
| Language | `screens/shared/light/language.png` | PARTIAL | Header, one grouped card, native name plus English name, check, and one Continue button. The globe illustration is not in the app. |
| Company | `screens/shared/light/company-switch.png` | PARTIAL | One grouped card, role icon, check on the selected membership, note banner, and one Continue button. Names come from memberships. |
| Settings appearance | `screens/shared/light/settings.png` | PARTIAL | Appearance is a grouped System / Light / Dark list with a check. Language, notifications, help, and privacy stay on the profile list. Unavailable rows do not open a new flow. |
| Profile | `screens/shared/light/profile.png` | PARTIAL | Header, initials, name, and contact from the API, grouped rows, and a bottom log-out button. Password change and devices stay unavailable. Extra master links stay because they are working routes. |
| Access denied | `screens/shared/light/access-denied.png` | PARTIAL | Centered card, icon, title, body, and a back button. |
| Error | `screens/shared/light/error-state.png` | PARTIAL | Centered card, icon, title, body, and retry when a retry action exists. |
| Offline | `shared:onboarding-offline` | PENDING_NATIVE | Sample queue counts from `offline-sync` are not shown. |
| Session expired | No V2.1 PNG | REFERENCE_MISSING | Uses the error-screen structure. |
| Subscription | `company:subscription` | PENDING_NATIVE | Sample “8 days” and “12 / 60” are not shown. |
| Feature locked | `company:feature-locked` | PENDING_NATIVE | No upgrade charge. |
| Role home | `TransportPro_Mobile_UI_V2_1/screens/company/light/owner-dashboard.png` and the dark PNG | PARTIAL | Owner shell kept. Income and preliminary stay unavailable. Outstanding uses recognised receivables when the owner has accounting read. No device screenshot was saved. |

## Phase 2 masters

These rows are not approved baselines. Light and dark PNGs were inspected for the list, detail, and form patterns. Dark PNGs exist beside the light files and were not overwritten. V2.2 PNGs still do not exist.

| Screen | Reference | Status | Notes |
|--------|-----------|--------|-------|
| Vehicles | `screens/company/light/vehicles.png` and dark | PENDING_NATIVE | Search, grouped cards, status badge, bottom add button, kit icons. Filters are all / active / inactive. The kit's running, empty, and service chips are not API statuses. |
| Vehicle detail | `screens/company/light/vehicle-detail.png` and dark | PENDING_NATIVE | Odometer uses `current_odometer`. Mileage stays unavailable. Driver history, documents, and partnership open. Loan and FASTag stay closed. |
| Vehicle form | `screens/company/light/vehicle-form.png` and dark | PENDING_NATIVE | Registration, type, model, opening odometer, and optional driver on create. Ownership is required by the API and is included. |
| Drivers | `screens/company/light/drivers.png` and dark | PENDING_NATIVE | Search and all / active / on leave. |
| Driver form and detail | `driver-form.png`, `driver-detail.png` | PENDING_NATIVE | Compensation type and salary fields for managers. Rate history is read-only. Suggested seed amounts are displayed from the API and are not saved by opening the screen. |
| Parties | `party-form.png` | PARTIAL | No party-list PNG. The list uses the same card pattern as pumps. No ledger. |
| Fuel pumps | `pumps.png`, `pump-form.png` | PENDING_NATIVE | Status filters match the kit. Rate history and effective date are on the detail. No pump payment. |
| Partners | `partners.png`, `partner-form.png` | PENDING_NATIVE | Subtitle states ownership, capital, and profit share are distinct. Type is shown on the card. The server filters status and search. No capital posting and no partner login. |
| Vehicle types, categories, locations, routes, materials | No single list PNG for each | PARTIAL | Same master list and form. Reached from More. Expense entry stays closed. |
| Documents and expiry | `documents.png`, `document-upload.png` | PENDING_NATIVE | Upload and authorized download. Bytes are not written to SQLite. Cache files named `attachment-*` are deleted on logout and company switch. |

## Phase 3 trips, diesel, and expenses

Light PNGs inspected: `screens/company/light/trips.png`, `create-trip.png`, and `screens/driver/light/assigned-trips.png`, plus the dark files beside them. Fuel entry is `screens/company/light/fuel-entry.png`. These rows are not approved baselines. No device screenshot was saved.

| Screen | Reference | Status | Notes |
|--------|-----------|--------|-------|
| Trips | `screens/company/light/trips.png` and dark | PARTIAL | Cards, status, and a bottom add button. The kit search field is omitted because the API has no search. Filters are the real statuses, not only the three kit chips. Sample TRP-001 is not shown. |
| Create trip | `screens/company/light/create-trip.png` and dark | PARTIAL | Vehicle, driver, dates, and origin. Choice chips and YYYY-MM-DD replace the kit dropdown and date picker. Both vehicle and driver are required together. |
| Trip detail | `screens/company/light/trip-detail.png` and dark | PARTIAL | Loads, history, mileage, quote, and actions. The kit header back and truck icon are not repeated on the tab root. |
| Driver trips | `screens/driver/light/assigned-trips.png` and dark | PARTIAL | Same list, scoped by the API. Freight is not rendered. The kit sync tab is not added. |
| Diesel | `screens/company/light/fuel-entry.png` | PENDING_NATIVE | Litres, odometer, pump, cash or credit, full tank, optional rate, and a private bill. |
| Expenses | `screens/company/light/expenses.png` and driver expense PNGs | PARTIAL | One form for every configured category. Separate garage and other screens from the kit are not separate routes. |
| Round trip and advances | `round-trip-report.png`, `driver-advance.png` | PARTIAL | Server totals only, and only for the permission that can read them. |
| Accounts | `screens/company/light/fastag.png`, `fastag-entry.png`, `expenses.png`, `driver-advance.png` and the dark copies | PENDING_NATIVE | Native lists and forms. EMI, salary payment, cash credit, aggregate toll, and refund use the API. Sample amounts are not copied. Live bank sync is not called. |

Tokens used: primary `#1264E8`, accent `#38BDF8`, light background `#F1F7FD`, dark background `#101E34`, dark card `#172C46`, success `#059669`. Muted text, lines, and amber come from the V2.1 stylesheet variables. Fonts are Inter, Noto Sans Gujarati, and Noto Sans Devanagari from `@expo-google-fonts`. The kit font files were not copied.

Light, dark, and system themes exist in code. English, Hindi, and Gujarati strings exist in code. Neither was photographed on a device.
