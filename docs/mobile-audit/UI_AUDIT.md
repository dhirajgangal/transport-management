# Mobile UI and usability audit (UI-01)

29 November 2026. Read-only audit of `mobile/` at commit `f72ab31` (no uncommitted changes under `mobile/`). No application code was changed. Method, environment and limits are in [UI_VERIFICATION.md](UI_VERIFICATION.md). Screen-by-screen reference matching is in [DESIGN_REFERENCE_MAP.md](DESIGN_REFERENCE_MAP.md).

Numbers in square brackets are screenshots in [evidence/ui-01/](evidence/ui-01/). "Observed" means seen on the Android emulator. "Source" means read in code and not exercised.

**Severity.** High: blocks a core task, can cause a wrong record or financial entry, or makes content unreadable. Medium: clearly slows or confuses. Low: polish.

IDs from the existing [MASTER_ISSUE_REGISTER.md](MASTER_ISSUE_REGISTER.md) are shown as `A-…`. That register stays authoritative for functional defects; this audit does not change any status in it.

## 1 · Verdict

The app works as a set of functions with sound safeguards, but it is not yet the designed product. 20 of 147 reference screens are recognisably followed, 68 exist in a different layout, and 59 are not built. Two navigation faults and the account-transfer form should be corrected before any visual work is judged.

### Keep as it is

- Identity boundary: query cache keyed and cleared by user and company; session-expiry screen; company switch. Driver deep links to accounts and parties showed "Permission not available" [326] [327].
- Driver screens showed no freight or party or pump balances in the screens captured [321] [322].
- Idempotency keys per form intent, in-flight disable, and the saved-transfer check / resend / discard flow (source).
- Blue palette, Inter and Noto fonts, card radius 19, 48 dp touch minimum.
- All 486 translation keys exist in English, Hindi and Gujarati.
- Money formatted in Indian grouping; unavailable values are not invented.
- Tab scroll position is preserved when switching tabs.

## 2 · Navigation and headers

| ID | Sev | Finding | Evidence | Cause / register | Proposed fix | Phase |
|----|-----|---------|----------|------------------|--------------|-------|
| N-01 | High | After opening a trip from Home, the Trips tab shows that trip instead of the list. Repeated tab presses kept the detail; back went to Home; the next tab press showed the detail again. | Observed [340] [341] | `trips/_layout.tsx` declares no initial route, so a push from Home creates a stack without the list (inferred) | Anchor each nested stack on its index; add a test that opens detail from Home and then presses the tab | UI-04, or earlier |
| N-02 | High | More → Partners → partner → back → back ends on Home, not More. | Observed | Partners, drivers, parties, diesel and others are sibling hidden tabs, so tab back returns to the first tab. Related to A-NAV-01, which fixed only the forward direction | History-based back, or move these screens into a stack above the tabs (decision D4) | UI-04 |
| N-03 | High | Trips, trip detail and forms, all diesel and expense screens, all accounts screens, document expiry and finance have no header and no on-screen back (a few have a bottom Back button). | Observed [040] [042] [060] [101] [114] [160] | Titles are inline 28 pt text | One `AppHeader` on every screen | UI-04 |
| N-04 | High | Content scrolls under the status bar and the status icons turn white on a light background. | Observed [023] [043] [160] [253] | Only `AppScreen` renders `StatusBar`; other screens pad inside the scroll content | `ScreenContainer` owns safe area, status bar and a fixed header | UI-04 |
| N-05 | High | Leaving a form with typed data discards it without asking. | Observed [029]–[031] on New vehicle | No remove-guard or back handler anywhere in source | Dirty-form guard for header back, hardware back and gesture | UI-04 |
| N-06 | Medium | `AppHeader` plus four inline back headers and a separate Home header. Back appears on tab roots (Vehicles, More). On Login it does nothing. On first company choice the back slot is blank. The right-hand tile is decorative except on Home. | Observed [001] [005] [020] [070]; source | A-ARCH-02 | Single header contract; no back on roots | UI-04 |
| N-07 | Medium | Offline and "API unavailable" banners cover the status bar. "Connection restored" stayed across several screens until a later connectivity update. | Observed [142] [144] | `OfflineBanner` sits above the safe area | Banner inside the container, below the header; auto-dismiss "restored" | UI-04 |
| N-08 | Medium | A failed detail load replaces the whole screen: no header, back, or padding. | Observed [144] | `ErrorState` returned bare | State components render inside the container | UI-06 |
| N-09 | Low | Bottom navigation shows on every form; references hide it on forms. | Observed | Tabs wrap every route | Decision D4 | UI-04 |

Worked as expected: vehicle edit → detail → list → Home; Drivers from Home and back; Accounts → Chart → back; More → company, language and subscription → back; logout then hardware back stayed on Login; hardware back on Home left the app.

## 3 · Forms, money and destructive actions

| ID | Sev | Finding | Evidence | Register | Proposed fix (client only; no API or rule change) | Phase |
|----|-----|---------|----------|----------|---------------------------------------------------|-------|
| F-01 | High | Account transfer shows two identical chip groups with no "From" or "To" label. | Observed [114] | new | Two labelled selectors; confirmation naming both accounts | Urgent |
| F-02 | High | The money confirmation shows only the amount and date, with a generic "Confirm". | Source `EntryForm.tsx` | A-FIN-05 | Summary rows (type, accounts or party, amount, date); verb button | UI-06 |
| F-03 | High | Users type database IDs: "Record id", "Receivable or payable id", trip number as an ID. | Observed [104] [161] [163] | A-FIN-02, A-FUNC-02 | Searchable selectors from existing list APIs | Correction A3/A4, then UI-08 |
| F-04 | High | Pressing Save on an untouched New trip form created a draft with no vehicle, driver or route, and returned to the list without a message. | Observed; trip `T2026110001` in the disposable database | new | Ask before saving an empty draft. Whether blank drafts are intended is your business decision | UI-07 |
| F-05 | Medium | Cancel, complete, verify, save advance and unassign driver send on one tap. Cancel trip looks the same as Assign. | Observed [042] [204]; source | A-FUNC-09 related | Confirmation and a danger style; keep the existing in-flight disable | UI-06/07 |
| F-06 | Medium | Logout dialog says "You are offline" while online. The restore dialog reuses the archive text. Archive and Restore are both offered on an active vehicle. | Observed [131] [023]; source `ProfileScreen.tsx`, `MasterDetail.tsx` | A-I18N-02 | Correct copy; show only the applicable action | Urgent / UI-06 |
| F-07 | Medium | No success feedback after a save; the screen just closes. | Observed; source `router.back()` | new | Toast after server acknowledgement | UI-06 |
| F-08 | Medium | Errors appear away from the button. After Save on a master form while offline, no message was visible; in source it sits in the scroll area below the fields. | Observed [142]; source `MasterForm.tsx` | A-FUNC-03 related | Inline field errors, scroll to first error, footer message | UI-06 |
| F-09 | Medium | Dates are typed as `YYYY-MM-DD`. Vehicles, drivers, parties and about 25 expense categories are chip walls. | Observed [047] [104] [324] | A-UI-01 | Date field and searchable bottom-sheet selector | UI-06 |
| F-10 | Medium | Trip detail is one long page of forms: assign, loads, history, mileage, quote, advances, report. | Observed [042]–[044] | A-ARCH-01 | Summary card, section cards, actions opened in sheets. Keep every action | UI-07 |
| F-11 | Medium | Driver diesel entry shows a "Vehicle" heading with nothing under it and no explanation. The test driver had no vehicle assignment. | Observed [323] | new | Explain and say whom to contact | UI-09 |
| F-12 | Medium | Driver trip detail shows an add-load form with a typed sequence number. | Observed [322] | A-FUNC-01, A-FUNC-09 | Per correction A4 | UI-09 |

## 4 · Visual design

| ID | Sev | Finding | Evidence | Proposed fix | Phase |
|----|-----|---------|----------|--------------|-------|
| V-01 | High | Dark theme uses `#1264E8` for text and icons on dark surfaces: 2.70:1 on cards, 2.06:1 on badges. The kit uses `#83C7FF` (7.80, 5.93); the token `primaryText` already exists. | Observed [203] [204]; computed | Use `primaryText` for text and icons | UI-03 |
| V-02 | Medium | Home hero gradient ends in light cyan (white text 2.14:1), has no sparkline, and permanently shows a large dash with "not loaded in this version". | Observed [010] | Kit gradient (4.55:1 at end); compact unavailable state; decision D7 | UI-07 |
| V-03 | Medium | Type is larger and less consistent than the reference: page titles 28 (20 places) or 22, kit 19; no line heights; text inputs fall back to the system font. | Observed; source | Central type scale | UI-03 |
| V-04 | Medium | Quick entry is seven shortcuts with flat glyphs; Diesel and Fuel share one icon. The reference has four actions (new trip, diesel, expense, receipt) with 3D icons. | Observed [010] | Restore the four actions; keep all module links in a second group | UI-07 |
| V-05 | Medium | No 3D icons, illustrations, onboarding or splash artwork from the kit. | Source | Copy needed WebP assets | UI-03/07 |
| V-06 | Medium | Accounts is a column of about twenty identical text buttons. | Observed [060] [061] | Grouped lists with icons and headings | UI-08 |
| V-07 | Medium | Raw values reach users: `active`, `owned`, `diesel`, `ton`, `monthly`, `in_progress`, `credit`, vehicle type `1`. | Observed [021] [223] [320] | Translate and resolve names (A-I18N-01) | UI-06/11 |
| V-08 | Medium | Developer wording on screens: "The server has no trip search", "Sample rows are not shown", "The same idempotency key is reused…" under Journal entries, "SQLCipher", "A provider named test is synthetic", and a "UI V2 / DEMO" footer. | Observed [001] [040] [111] [350] [353] | Plain user wording; decision D6 | UI-06 |
| V-09 | Medium | Vehicle detail shows odometer 11,234.5 km in the hero and "Odometer (km) 0.0" below; the lower one is the opening odometer. The status row is labelled "Active". | Observed [021]; source `catalog.ts` | Correct labels | UI-08 |
| V-10 | Low | Names and subtitles truncate: "Novemb…" in the home header, pump names in titles. | Observed [010] [088] [250] | Two-line titles, wrap subtitles | UI-04 |
| V-11 | Low | "Edit" as a title with no record name. Light success badge is 3.24:1. | Observed [024] [020]; computed | Contextual title; `#047857` on light | UI-04/03 |
| V-12 | Low | At 360 dp and 1.3 font scale, header plus pinned footer leave little room; Profile shows one row. | Observed [256] | Collapsing header, footer scrolls on short screens | UI-11 |
| V-13 | Low | Gujarati keeps "System / Light / Dark", "offline entries" and "SaaS billing" in English. | Observed [231]; string comparison | Translate; native-speaker review | UI-11 |

## 5 · Motion, feedback and states

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| M-01 | Medium | None of the 36 `Pressable` controls has a pressed style or Android ripple. | Source |
| M-02 | Medium | No haptics, tab animation, sheet, toast or success state. The only motion is the stack default, a modal fade and the unused skeleton. | Source |
| M-03 | Medium | Loading is a centred spinner; `SkeletonLoader` is never used. | Observed [148] [149]; source |
| M-04 | Medium | Empty states are two lines of text with no icon or next action, worded for developers. | Observed [136]–[138] |
| M-05 | Low | Pull-to-refresh exists only on Home, Trips, Diesel, Expenses and master lists. | Source |
| M-06 | Low | When the server was stopped, already-mounted tabs kept showing earlier results, marked only by the banner. | Observed [146] [147] |

## 6 · Workflow review

Tap counts are from Home in the current app.

### Owner

| Task | Today | Friction | Target |
|------|-------|----------|--------|
| New trip | Trips → New trip (2) | Home has no "New trip"; chip walls | 1 tap from quick entry |
| Diesel entry | Diesel → Diesel entry (2) | Opens a list first | 1 tap |
| Receive money | Accounts → Party receipts → Add (3) | Typed receivable ID | 1 tap to a guided form |
| See what is owed | Home figure, or Accounts → Party ledger → chip | No receivables list | Tap the figure (needs a list screen) |
| Find a trip | Trips, filter by status | No search; API has none | Keep honest; do not add a false search |

### Office staff

Home is the owner layout without figures, so the top of the screen is only shortcuts and recent trips [300]. The reference gives staff a "waiting for verification" hero and list. Building it needs a client query over existing trip statuses; confirm in UI-08 that no new API is needed.

### Driver

| Need | Today | Reference |
|------|-------|-----------|
| See my current trip | A list headed "Today's work" that includes draft and completed trips [320] | Active-trip card with "Open trip" |
| Add diesel, expense, load, photo | Diesel and expense lists; load inside trip detail | Four large tiles |
| Know what is saved | No sync status | Sync card and tab (sync is disabled until Phase 5.1; show status honestly, no fake queue) |
| Enter data simply | Typed dates and trip ID, about 20 category chips, English technical copy [323] [324] | Short forms, defaults, large selectors |

For drivers: prefill trip and vehicle from context, default the date to today, show the most used categories first with "More", keep 48 dp or larger targets, and avoid explanatory paragraphs.

## 7 · Technical and dependencies

Expo `58.1.0`, React Native `0.88.1`, React `19.3.0`, Expo Router, TypeScript strict. Checked in `node_modules` and `expo/bundledNativeModules.json`.

| Package | State | SDK 58 expects | Use |
|---------|-------|----------------|-----|
| `react-native-safe-area-context` 5.11.1, `react-native-screens` 4.30.1, `react-native-svg` 15.16.0 | direct | match | keep |
| `react-native-reanimated` | 4.8.0, only transitive (peer of Expo Router) | 4.7.1 | add as direct with `npx expo install` |
| `react-native-worklets` | 0.14.0, transitive | 0.13.0 | same |
| `react-native-gesture-handler` | 3.5.0, transitive | ~3.3.0 | add only if sheets need gestures |
| `expo-blur` | not installed | ~58.0.6 | selective glass |
| `expo-haptics` | not installed | ~58.0.8 | feedback |
| `expo-linear-gradient` | not installed | ~58.0.4 | not needed if `react-native-svg` or React Native `backgroundImage` serves |
| `lottie-react-native` | not installed | ~7.5.0 | optional (D5) |
| `@react-native-community/datetimepicker` | not installed | 9.2.1 | date field (D5) |
| `expo-glass-effect` | transitive 58.0.6 | ~58.0.6 | iOS 26+ only; not planned |

The version mismatch on transitive packages is a risk today only if app code imports them. `expo-doctor` was not run in this audit.

SDK 58 documentation ([BlurView](https://docs.expo.dev/versions/v58.0.0/sdk/blur-view/), [Haptics](https://docs.expo.dev/versions/v58.0.0/sdk/haptics/), [Reanimated](https://docs.expo.dev/versions/v58.0.0/sdk/reanimated/)), read 29 November 2026: Android blur needs a `BlurTargetView` and `blurTarget`; `blurMethod` defaults to no blur; Android 12 and later use the efficient path; the blur view must render after dynamic content such as lists. Android haptics should use `performAndroidHapticsAsync`; the page does not list Expo Go, so confirm on a device. Reanimated's Babel setup is automatic with `babel-preset-expo`.

## 8 · Performance baseline

Android emulator, Expo Go, development bundle. Not representative of a release build or a low-end phone; use only for before/after on the same setup.

| Screen, 8 swipes | Frames | Janky | p50 | p90 | p95 | p99 |
|------------------|--------|-------|-----|-----|-----|-----|
| Profile | 181 | 1.10% | 17 ms | 18 ms | 23 ms | 34 ms |
| Accounts home | 179 | 1.12% | 19 ms | 21 ms | 21 ms | 24 ms |

`dumpsys gfxinfo` also reported legacy jank of 10.5% and 74.9%. Process memory (PSS) was about 445 MB including Expo Go. Master lists use `FlatList`; Profile, Accounts home and detail screens are plain scroll views, which is acceptable at current row counts.

## 9 · Follow-ups outside this programme

- `mobile/.env` points at port 8000, the developer API on the development database. Anyone opening the emulator app from port 8081 and signing in reaches that database.
- Documented test totals in `docs/MOBILE_PROGRESS.md` are older than today's run (386 tests).
- Account statements showed little or no content (payment account: title and Back only) [160] — A-FUNC-10.
