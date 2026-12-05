# Premium mobile UI/UX programme — progress and approval

This programme sits beside `docs/DEVELOPMENT_ROADMAP.md` and `docs/mobile-audit/CORRECTION_ROADMAP.md`. It replaces neither.

## Status on 29 November 2026

**Approval.** The owner answered "Approve recommendations" on 29 November 2026. This accepts UI-01, UI-02 and the recommendation in each of D1–D11, and authorises UI-03 up to and including the UI-07 pilot, starting with the urgent fixes (D9). Work stops again after the pilot. Commits, pushes, visual baselines and rollout beyond the pilot are not authorised.

| Phase | Scope | Status |
|-------|-------|--------|
| UI-01 | Design and usability audit | **Approved** — `UI_AUDIT.md` |
| UI-02 | Reference mapping | **Approved** — `DESIGN_REFERENCE_MAP.md` |
| UI-03 | Tokens and typography, assets | Approved with the pilot |
| UI-04 | Header, container, navigation, back, unsaved changes | Approved with the pilot |
| UI-05 | Glass and motion | Approved in part, as built (see below) |
| UI-06 | Components | Approved with the pilot |
| UI-07 | Pilot | **Approved** 29 November 2026 ("Approve pilot") |
| UI-08 | Owner and staff rollout | **Approved** 29 November 2026 ("Approve UI-08"), including the ledger wording; rows held back remain |
| UI-09 | Driver rollout | **Approved** 2 December 2026 ("Approve UI-09"); items held back remain |
| UI-10 | Light and dark | **Approved** 2 December 2026 ("Approve UI-10"), including the light error colour |
| UI-11 | Languages and accessibility | **Approved** 3 December 2026 ("Approve UI-11"); open items listed below remain |
| UI-12 | Android and iOS verification | Not started |
| UI-13 | Performance and regression | Not started |

No commit or push. The list of modified application files is kept below.

## Languages and accessibility (UI-11), 3 December 2026

Approved 3 December 2026. UI-12 and later are not started. No visual baseline. Evidence and limits: `UI_VERIFICATION.md`.

Owner (45) and driver (11) screens were walked on Android in Hindi and Gujarati at 360×640 dp and font scale 1.3, and selected driver screens at font scale 2.0.

| Found | Fix |
|---|---|
| **Crash:** 14 accounting list screens looped until React stopped them ("Maximum update depth") when rendered with no active company, for example on a link that starts the app. Present before this programme. | one shared, stable permission list (`usePermissions`) |
| Filter buttons were 40 dp high | 48 dp |
| On a small screen the FASTag reconciliation controls covered the list, and repeated its note | a pinned footer takes at most 45% of the screen and scrolls; note shown once |
| Built-in account names showed in English | the account's Hindi or Gujarati name is used |
| "L" for litres, ten status words and Gujarati "Offline" were untranslated | translated |
| Driver expense categories broke words apart at font scale 2.0 | one column when text is that large |

Every control found had a screen reader name.

Still open:

- Expense category, vehicle type and other names typed or seeded on the server show as stored, mostly English.
- Server error messages are in English.
- A link that cold-starts the app on a screen shows "Permission not available": the session is restored only from the start screen.
- At font scale 2.0 the tops of some Gujarati header marks look slightly cut.
- Hindi and Gujarati wording needs a native reader.

## Light and dark (UI-10), 2 December 2026

Approved 2 December 2026. UI-11 and later are not started. No visual baseline. Evidence and limits: `UI_VERIFICATION.md`.

Every reachable owner screen (45) and driver screen (11) was captured in both themes on Android, with the main sheets and states. Contrast of the theme colours was computed. This was a visual review by eye, not a pixel comparison.

| Fault found | Fix |
|---|---|
| Light error text was 4.2:1 on the soft fill and 4.48:1 on the page | `#C81E1E` in place of the kit's `#DC2626` (4.9:1 to 5.7:1) |
| Muted text on the dark hero panel could fall to 4.2:1 over white artwork | panel fill 0.82 → 0.86 |
| Loading spinner, pull-to-refresh and one icon used the button blue on dark (2.7:1) | the dark text blue; refresh disc follows the card colour |
| Root screen changes and the start-up spinner had no themed background | theme background |
| The app's theme choice did not reach system surfaces | the choice is passed to the system (`Appearance.setColorScheme`); text cursor and iOS keyboard and calendar follow |
| Driver home "Open trip" was solid blue; the reference uses the soft button | soft button |

Still different, for your decision or a later phase:

- The Android date dialog is white even in dark. It stayed white with the whole phone in dark, so Expo Go draws it that way; an installed build is not verified.
- Field and card borders are faint (about 1.2:1 to 1.8:1). They follow the design kit; stronger borders would change the approved look.
- The disabled button on FASTag reconciliation is very faint in light.
- Accounting entry forms still use the older chip controls (correction A3).

## Driver rollout (UI-09), 29 November 2026

Approved 2 December 2026. UI-10 and later are not started. This programme made no commit or push; the work up to the upload fix is in commit `4e0d331`, made by the owner. No visual baseline. Evidence and limits: `UI_VERIFICATION.md`.

### Faults found

| Fault | State |
|---|---|
| **U-01 File upload failed on the device (high)** | **Fixed** 29 November 2026 on your instruction ("Fix upload"); Android evidence. Two causes: Expo's `fetch` rejects the `{ uri }` file part the app built; and in Expo Go the picker's cache copy is outside the folder the app may read. The app now sends the file's bytes, and on Android reads the original file instead of a copy (receipts, documents and FASTag statements). |
| **S-01 Server lets a driver read another driver's trip mileage (high)** | **Open.** On the isolated server the test driver received 200 from `GET /trips/{id}/fuel-mileage/preview` for another driver's trip; trip, history, report and advances were refused. `TripMileageController::denyRead` checks that the trip has some driver, not that it is this one. A separate session was proposed and started; it did not run because the disk had too little free space. |

| Area (V2.1 reference) | Done | Intentional differences from the reference | Status |
|---|---|---|---|
| Driver home (`dashboard`) | Current or next trip card with "Open trip", Diesel and Expense tiles, parked-vehicle note, recent trips | No load or photo tile; no sync status (not built); module links kept below | PARTIAL, awaiting approval |
| Trips (`assigned-trips`, `trip-history`) | "My trips" with status filters | No search; history is the Completed and Verified filters | PARTIAL, awaiting approval |
| Trip (`active-trip`, `start-trip`, `trip-completion`) | Diesel and Expense tiles; start and complete sheets name the vehicle, route and number of loads; advance and profit sections left out | Footer is the next trip step; no completion checklist, date field or photo tile; mileage and quote kept below | PARTIAL, awaiting approval |
| Diesel (`fuel-entry`) | A single assigned vehicle is already chosen; an empty vehicle list is explained | Vehicle is shown as a field | PARTIAL, awaiting approval |
| Expense (`expense-categories`, `expense-form` and the category screens) | One tap for eight common categories; trip filled in where it is known | One form for every category (earlier decision); no per-category entry counts | PARTIAL, awaiting approval |
| Receipt (`receipt-photo`, `photo-preview`) | Preview, choose another, remove | File picker only; no camera (needs a new package) | PARTIAL, awaiting approval |
| Profile (`driver-profile`) | As approved in the pilot | No licence or driver-type rows | PARTIAL, awaiting approval |

### Held back

| Item | Waits for |
|---|---|
| Add load with a typed sequence number (F-12), typed trip ID | Correction A4 |
| Driver compensation and advance screens, optional freight | A permission decision; freight stays hidden |
| Licence and driver type on the profile | Your decision on driver access to the drivers list (A-SEC-04) |
| Camera capture | Approval to add `expo-image-picker` |
| Stops, sync queue, location | Not built |

### Behaviour changes to confirm (UI-09)

- Home → Expense fills the trip only when exactly one trip is in progress. Home → Diesel adds no trip, as before.
- Diesel pre-selects the vehicle when the driver has exactly one. It does not count as unsaved input.
- Driver trip details no longer show the two "not shown for this login" cards.
- Driver diesel and expense rows now show pump and category names. The server lists only pumps and trip categories to a driver. (UI-08 hid them.)
- Every role: a chosen receipt is previewed, and closing the picker keeps the earlier choice.
- Every role: home trip lists now refresh after a trip is started, completed or saved. Found stale on the device and fixed.

F-11 is fixed. App only: no API request body, permission rule, calculation or backend file was changed.

## Owner and staff rollout (UI-08), 29 November 2026

At the UI-08 gate UI-09 had not started. Evidence and limits: `UI_VERIFICATION.md`.

Approval of the pilot was read as permission to start the rollout, one phase at a time.

| Area (V2.1 reference) | Done | Intentional differences from the reference | Status |
|---|---|---|---|
| Vehicles, drivers, parties, pumps, partners, supporting masters (`vehicles`, `drivers`, `parties`, `pumps`, `partners`) | Search field, one-row filter, grouped rows, translated badges, empty state with action | No filter icon; filters are the API statuses | PARTIAL, awaiting approval |
| Record detail (`vehicle-detail`, `driver-detail`) | Summary card, tiles on vehicles, worded facts, section rows, footer edit, archive below | Sections open in sheets, not screens; a facts card is added; mileage stays unavailable; no allowance tiles on drivers | PARTIAL, awaiting approval |
| Master forms (`vehicle-form`, `driver-form`, `party-form`, `pump-form`, `partner-form`) | Searchable selectors, calendar dates, phone and number keyboards, missing field named at the button | One card for all fields | PARTIAL, awaiting approval |
| Documents (`documents`, `document-upload`, `ownership`) | Expiry list with badges; upload, partnership, pump rates, driver login and assignment in sheets | Upload is a sheet; no expiry search or filter | PARTIAL, awaiting approval |
| Diesel and expenses (`fuel-history`, `fuel-entry`, `expenses`, `expense-entry`) | Grouped rows with names, summary detail, selectors, calendar, footer save | No search or filter (API has none); trip is still typed as an ID | PARTIAL, awaiting approval |
| Accounts (`payment-accounts`, `loans`, `capital-ledger`, `party-ledger`, `pump-ledger`, `fastag`, `monthly-closing`) | Home grouped under six headings; grouped record rows; ledger selectors and summary | No balances on account rows; no ledger tiles; periods are a list only | PARTIAL, awaiting approval |
| Staff home (`staff-dashboard`) | Count and list of completed trips waiting to be verified (needs trip management) | No expense verification list or diesel tile | PARTIAL, awaiting approval |
| Subscription and states (`subscription`, `feature-locked`, `tenant-access-restricted`, `error-state`, `access-denied`, `offline-sync`) | Plan card, state cards, connection icon on errors, back on the restricted screen | No plan usage, invoices or sync queue (not built) | PARTIAL, awaiting approval |

### Held back, as planned

| Rows | Waits for |
|---|---|
| Receipt, pump payment, transfer, loan, EMI, capital, salary and FASTag entry forms | Correction A3 |
| Load, advance and compensation forms; typed trip and record IDs (F-02, F-03, F-12) | Corrections A3 and A4 |
| Statement rows (`bank-statement`, FASTag, capital) | Correction A5 |
| Receivables and unallocated lists, trip stops, freight calculator, team, reports, plan screens, tracking | Not built; need a product or API decision |
| `period-locked` and a trip verification checklist | Not built; the server message and the verify sheet are shown instead |

### Behaviour changes to confirm (UI-08)

App only. No API request body, permission rule, calculation or backend file was changed by this work.

- **Ledger labels.** The party and pump ledger now call the large figure "Outstanding receivables" or "Outstanding payables" (the API field it shows) and label the second, formerly unlabelled figure "Closing balance". Before, "Closing balance" labelled the large one. Please confirm the wording.
- Unassigning a driver now needs a second, named tap.
- Vehicle, driver and pump sections open in sheets; assignment history is no longer open by default. Leaving the screen with typed sheet input asks first.
- When editing a master, a stored choice or date cannot be cleared: the server would have kept it (correction A5 owns clearing).
- Dates use a calendar, except the pump rate's effective date, which also accepts a time.
- Repeated taps are blocked on master, sheet, diesel and expense saves.
- New reads: staff home asks for completed trips; diesel and expense rows ask for the master name list (owner and staff only). Pull to refresh on Home now repeats only the reads that role makes.
- Wording: "Odometer (km)" on create is "Opening odometer (km)"; Hindi and Gujarati "Owned" no longer reads "Ownership"; the FASTag import button reads "Upload statement"; statements say that rows are not shown.

### Findings after UI-08

| Finding | State |
|---------|-------|
| F-05 | Fixed, including unassign |
| N-05 | Fixed, including the former inline sections |
| F-08, F-09, F-10 | Fixed on rebuilt forms; accounting entry forms wait for A3 |
| V-06, V-09 | Fixed |
| V-07 | Fixed on rebuilt screens; the free-text fuel type and unit still show the stored word in the edit form |
| V-08, M-01 to M-04 | Accounting entry forms and the saved-transfer panel still use the older controls |
| F-02, F-03, F-12 | Open |
| F-11 | The vehicle selector now explains an empty list; completed in UI-09 |

New shared pieces: `SearchField`, `InfoNote`, `StateCard`, `MasterPanels`, `useSendOnce`, `valueLabel`, `useEntryNames`. No new package.

## Pilot result (UI-07), 29 November 2026

At the time of the pilot gate nothing beyond the pilot was authorised. Evidence and limits: `UI_VERIFICATION.md`.

| Screen | Reference | Done | Intentional differences from the reference | Status |
|--------|-----------|------|--------------------------------------------|--------|
| Login | `shared/login` | Header surface, truck artwork, app font in fields, aligned Show, lock icon, busy button | No back (root screen); artwork added from `welcome` (D1); demo footer removed | PARTIAL, awaiting approval |
| Owner dashboard | `company/owner-dashboard` | Gradient hero with artwork and frosted panel, stat cards, four entry actions with 3D icons, grouped recent trips, skeletons | Outstanding collection in the hero (D7); no sparkline (no series from the API); no left header tile; "All modules" kept below | PARTIAL, awaiting approval |
| Trip list | `company/trips` | Header with count, one-row status filter, grouped rows, skeleton, empty state with action | No search (API has none); filters are the six real statuses | PARTIAL, awaiting approval |
| Trip details | `company/trip-detail` | Summary card, load list, section cards, sheets for trip actions, loads and advances (unassigning a driver is still one tap) | Rows instead of two figure tiles; footer is the next trip step; "Add load" under the list | PARTIAL, awaiting approval |
| Create trip | `company/create-trip` | Searchable selectors, calendar fields, footer save, unsaved guard, empty-draft question, success message | Three titled cards; all API fields kept | PARTIAL, awaiting approval |
| Bottom navigation | kit `nav` | Sliding indicator, hidden above forms and detail screens, correct tab state | Frosted on iOS only; solid on Android, where nothing scrolls beneath it | PARTIAL, awaiting approval |
| Profile and Settings | `shared/profile`, `shared/settings` | Split into More, Profile, Settings and Masters; logout confirmation | Driver tabs are Home, Trips, Profile; More also keeps a Log out button; no privacy row (none exists) | PARTIAL, awaiting approval |

Side-by-side images (reference, before, after, light and dark): `evidence/ui-07/compare/`.

### Applied to every screen, not only the pilot

Shared header, screen container, status bar, back behaviour, connection banner and unsaved-changes guard on the master, trip, diesel, expense and accounting forms. Other screens keep their old bodies until UI-08 and UI-09.

### Audit findings after the pilot

| Finding | State |
|---------|-------|
| N-01, N-02, N-03, N-04, N-06, N-07, N-08, N-09 | Fixed; Android evidence |
| N-05 unsaved changes | Fixed on main forms. Inline sections (document upload, partnership, pump rate) are not guarded |
| F-01 transfer labels, F-06 dialog copy and restore | Fixed |
| F-04 empty draft | Fixed (asks first) |
| F-05 one-tap actions | Fixed for trip cancel, complete, verify, assign and advance. Unassign driver still sends on one tap |
| F-07 success feedback | Trip, diesel, expense, master and accounting saves |
| F-08, F-09, F-10 | Fixed on pilot screens; other forms in UI-08 |
| F-02, F-03, F-11, F-12 | Open (corrections A3, A4; UI-09) |
| V-01, V-02, V-03, V-04, V-05, V-10, V-11 | Fixed in shared tokens and pilot screens |
| V-06, V-07, V-09, V-13 | Open or partly open (UI-08, UI-11): raw values still show on vehicle, driver and accounting screens |
| V-08 developer wording | Pilot and shared strings rewritten; some accounting and master sentences remain |
| M-01 to M-04 | Fixed in shared components; older inline buttons on accounting and master screens have no press feedback yet |

### Not built from the plan

Frosted header, centre-screen transitions beyond the native stack, staggered list arrival, animated success check, expandable sections, a separate `SearchBar`, Lottie.

### Behaviour changes to confirm

All are in the app only. No API request, permission, calculation or backend file changed.

- A blank trip draft is saved only after "Save draft".
- Trip start, complete, verify, cancel and assign open a sheet; the named button sends. Assign now asks for both vehicle and driver before sending.
- An advance asks for amount and date, then shows a confirmation.
- Repeated taps are blocked on trip actions, add load, trip save and sign-in.
- Switching company clears the navigation history.
- Restore appears only on a vehicle that is not active.
- The "Finance — not in this version" row is gone; its route remains.

### Packages added (D5)

`expo-blur` 58.0.6, `expo-haptics` 58.0.8, `react-native-reanimated` 4.7.1, `react-native-worklets` 0.13.0, `@react-native-community/datetimepicker` 9.2.1 (adds its config plugin to `app.json`). Lottie deferred.

### Modified files

All under `mobile/`: route files (tabs moved into `app/(app)/(tabs)/`, nested stack layouts removed, `settings` and `masters` routes added), `src/theme`, `src/components` (`BrandMark` and `ModuleCard` removed as unused), `src/features`, `src/navigation`, `src/motion`, `src/utils/dates.ts`, `src/i18n/resources.ts`, `assets/kit/`, tests, `jest.config.js`, `jest.setup.js`, `package.json`, `package-lock.json`, `app.json`. Documents: this folder, `docs/MOBILE_PROGRESS.md`, `docs/MOBILE_SCREEN_MAP.md`. `git status -- mobile docs` lists them.

## Relation to existing corrections

| Existing item | Relation | Proposal |
|---------------|----------|----------|
| A-NAV-01 (hidden tabs) | N-01 and N-02 are further back-navigation faults | Record in the register and fix in UI-04, or first as a small correction (D9) |
| A3 financial forms, A4 trip workflow | Own the ID pickers, load rules and confirmations (F-02, F-03, F-12) | UI supplies components; A3/A4 own behaviour. Redesign of those forms follows them |
| B "Reference UI" batch (A-I18N, A-UI-01, A-ARCH-04) | Overlaps this programme | Treat UI-03 to UI-11 as batch B (D9) |
| A5 lists and statements | Statements need rows before redesign | UI-08 after A5 |
| Phase 5.1 (SQLCipher, sync) | Sync screens depend on it | No fake queue or sync tab before it |
| GPS, live payments, reports | Not built | Out of scope |

Statuses of those items were read from the documents, not re-verified here.

## Decisions (recommendations approved 29 November 2026)

| # | Decision | Recommendation |
|---|----------|----------------|
| D1 | Which design leads? V2.1 differs from the earliest concept board (centre add button, truck photos, richer imagery). | V2.1 for structure; the board for atmosphere only |
| D2 | Centre or floating add button | No. Keep V2.1 tabs and footer action |
| D3 | Type 1–2 dp larger than the kit's 10–11 px | Approve |
| D4 | Navigation: hide tab bar on forms, and move secondary screens into a stack above the tabs | Approve both; if not, apply the minimal anchoring and history fix |
| D5 | New dependencies: `expo-blur`, `expo-haptics`, pinned Reanimated and worklets, date picker; Lottie | Approve the first four; defer Lottie and use Reanimated |
| D6 | Remove "DEMO" footer, developer sentences and the dead "Finance — not in this version" row | Approve; keep accounting caveats in plain words |
| D7 | Home hero while monthly income is unavailable | Keep the hero; show the real outstanding collection there, with income marked unavailable below |
| D8 | Split "More" into Profile, Settings and Masters as in the reference; driver tab names | Approve split; drivers keep three tabs with "More" renamed "Profile" until sync exists |
| D9 | Fix F-01, N-01, N-02 and F-06 before the pilot, and fold batch B into this programme | Approve |
| D10 | Should an entirely empty trip draft be allowed from mobile? | Business decision; recommend asking for confirmation |
| D11 | Visual baselines | None until you approve exact screenshots |

## Plan (UI-03 to UI-07 now carried out)

| Phase | Deliverables | Main files | Exit evidence |
|-------|--------------|-----------|---------------|
| UI-03 | Colour, type, space, radius, elevation, glass, motion tokens; copied WebP assets | `src/theme/*`, `AppText`, `AppInput`, `assets/` | tsc, lint, tests; token contrast table; before/after of pilot screens |
| UI-04 | `AppScreen` container, `AppHeader`, back rules, dirty guard, tab bar structure, banner | `components/AppScreen`, `AppHeader`, `BottomTabBar`, `app/**/_layout.tsx`, `navigation/` | back matrix on Android; navigation tests; identity tests unchanged |
| UI-05 | `AnimatedPressable`, motion presets, haptics, `GlassSurface` with fallback | `motion/`, `components/` | reduced-motion check; request counts; frame times |
| UI-06 | Component set in `DESIGN_SYSTEM.md` §7 needed by the pilot | `components/` | component tests; light and dark; three languages |
| UI-07 | Pilot | below | per-screen comparison; **stop for approval** |
| UI-08 to UI-13 | Rollout, driver, themes, languages, platforms, regression | — | later gates |

Before UI-04, re-read the Expo SDK 58 documentation for each API, as `mobile/AGENTS.md` requires.

## Pilot scope

| Screen | Reference | Changes | Must stay |
|--------|-----------|---------|-----------|
| Login | `shared/login` (and `welcome` artwork if D1) | header surface, field styling, Show alignment, kit icon, truck artwork, busy button | auth calls, error classes, no start path that skips login |
| Owner dashboard | `company/owner-dashboard` | hero (D7), stat cards, four quick actions with 3D icons, grouped recent trips, skeletons | role and permission gating; unavailable values; all module links |
| Trip list | `company/trips` | header, segmented filter, grouped rows with vehicle and route, empty/error/skeleton | status filters, paging, driver stripping; **no search** (API has none) |
| Trip details | `company/trip-detail` | summary card, load list, section cards, action footer, sheets for forms, confirmations | every action and permission rule; idempotency |
| Create trip | `company/create-trip` | card form, selectors, date fields, dirty guard, footer save, success toast | same request body; offline refusal; assign-both rule |
| Bottom navigation | kit `nav` | indicator, frosted fill with fallback, correct tab state (N-01, N-02) | role-based tabs |
| Profile and Settings | `shared/profile`, `shared/settings` | split per D8, grouped rows, logout dialog copy | logout, company switch, language, theme |

Staff and driver are checked on shared pilot screens so nothing leaks or breaks; their own redesign waits for UI-08 and UI-09.

**Pilot acceptance:** light and dark; English, Hindi, Gujarati; 390×844 and 360×640; font scale 1.0 and 1.3; reduced motion; Android back matrix; before, after and reference side by side; tsc, lint, Jest; financial double-tap check; performance against the baseline; iOS marked unverified unless a simulator or device is available.

## Files added by UI-01 and UI-02

- `docs/mobile-audit/UI_AUDIT.md`
- `docs/mobile-audit/DESIGN_REFERENCE_MAP.md`
- `docs/mobile-audit/DESIGN_SYSTEM.md`
- `docs/mobile-audit/ANIMATION_GUIDELINES.md`
- `docs/mobile-audit/UI_PROGRESS.md`
- `docs/mobile-audit/UI_VERIFICATION.md`
- `docs/mobile-audit/evidence/ui-01/` (screenshots)

No existing document was edited.
