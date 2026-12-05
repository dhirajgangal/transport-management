# UI programme — verification record

## UI-01 / UI-02 · 29 November 2026

Read-only audit. No file under `mobile/` changed: SHA-1 of every file outside `node_modules/` and `.expo/` matched before and after. No screenshot here is an approved baseline.

### Environment

| Item | Value |
|------|-------|
| Device | Android emulator `emulator-5554`, Android 16, 1080×2400 at 420 dpi (411×914 dp); reference is 390×844 |
| App | Expo Go 58.0.6, development bundle, Expo SDK package 58.1.0 |
| Metro | a second instance on port 8082 with `EXPO_NO_DOTENV=1` |
| API | `scripts/c3-1-isolation/run.sh api`, `127.0.0.1:8047` |
| Database | disposable MySQL on `127.0.0.1:33417`, database `transportpro_c31_verify`, own data directory in the session scratchpad |
| Backend code | the working tree at the time; commit `2e9d97c` appeared during the session and does not touch `mobile/` |
| Commit audited | `f72ab31` |

### Isolation

The emulator app was found connected to the existing Metro on port 8081, whose `mobile/.env` points to `10.0.2.2:8000`. Port 8000 is the developer API on the development database. Before anything else, one passive screenshot was taken (kept outside the repository). The app was not tapped in that state.

| Check before sign-in | Result |
|----------------------|--------|
| Harness network canary against another port | refused |
| `GET /__isolation` | port 33417, `transportpro_c31_verify`, disposable data directory |
| Served bundle searched for API origins | only `10.0.2.2:8047/api/v1` |
| Emulator TCP connections after switching | to 8082; none to 8081 |
| Watch for emulator connections to 8000, 8001, 3306 (every 0.5 s, whole session) | none recorded. Polling can miss very short connections; the bundle check is the main evidence |

Not touched: ports 3306, 8000, 8001, the development and production databases, the existing Metro and API processes, `references/accounting/`.

### Synthetic data

A copy of `QaLogisticsSeeder` with its database-name check changed to the disposable database, run from the scratchpad behind the isolation guard. Additions: a driver login linked to one driver and three trips, a second empty company, Hindi and Gujarati sample names. Faker names were replaced with sample names. No client workbook was read.

Writes made during testing, all in the disposable database: sign-ins and sign-outs, language preference, one blank draft trip (finding F-04), and deletion of access tokens to force the session-ended screen. No financial entry was submitted. Archive and delete dialogs were cancelled.

### Commands

| Command in `mobile/` (Node 26.13.1) | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 14 suites, **386 passed** |
| `expo-doctor`, backend tests | not run |

These are a baseline; no code changed.

### Observed

| Area | Coverage | Evidence |
|------|----------|----------|
| Owner | login states, keyboard, company choice, home, vehicles, drivers, parties, pumps, partners, masters, trips, diesel, expenses, accounts, profile, subscription | 001–178 |
| Staff | home, trips, trip detail, accounts, profile, vehicle detail | 300–306 |
| Driver | home, trips, detail, diesel, expense, profile, empty lists, denied deep links | 320–330 |
| Dark theme, English | home, lists, detail, forms, accounts, profile, language | 200–210 |
| Gujarati, light | 14 captures | 220–233 |
| Hindi, light | 8 captures | 240–247 |
| Hindi, 360×640 dp, font 1.3 | 8 screens | 250–257 |
| Empty | second company | 135–139 |
| Offline and server down | airplane mode; API stopped | 140–147 |
| Loading | API paused | 148, 149 |
| Dialogs | logout, archive; cancelled | 131, 133 |
| Back navigation and tabs | scripted chains with hardware and header back | findings N-01, N-02; 029–031, 340, 341 |
| Session and state screens | offline, denied, error, restricted, session ended | 350–357 |
| Scroll frames | two screens | `UI_AUDIT.md` §8 |

Many screens were opened with deep links (`exp://…/--/route`). Back behaviour after a deep link is not evidence; the back findings come from tapped paths. Files 001–003, `_after-back`, `_devmenu` and `_forgot` in `evidence/ui-01/` were included in commit `2e9d97c`, made by someone else while this audit was running; the three underscore files were scratch shots, since deleted from the working tree, and the keyboard shot 003 was later retaken. Neither the commit nor those deletions were changed further by this audit.

### Not verified

- **iOS: nothing.** Only Xcode command-line tools are installed; no simulator.
- Physical Android device, low-end performance, release build, tablet. The app is portrait only.
- Reduced motion (the app has almost no custom motion), TalkBack or any screen reader, switch access.
- Keyboard overlap on forms other than login and New vehicle.
- Pull-to-refresh gesture, file picker, camera, attachment upload and download.
- Successful financial posting, pending-transfer recovery screens, subscription states with a plan.
- Dark theme in Hindi or Gujarati; Gujarati at small size or large font; staff and driver in dark theme.
- Dark reference PNGs were sampled, not all viewed.
- Native splash and app icon.

### Cleanup

Emulator font scale, display size and density, night mode, airplane mode, hard-keyboard setting and the Expo Go tools button were returned to their starting values. The app was signed out. Expo Go was left stopped. Metro 8082, API 8047 and MySQL 33417 were stopped.

**Before using the emulator again:** opening the project from the Metro on port 8081 and signing in uses the developer API on the development database.

## Approval status

| Gate | Status |
|------|--------|
| UI-01 audit | approved 29 November 2026 |
| UI-02 mapping | approved 29 November 2026 |
| UI-07 pilot | approved 29 November 2026 ("Approve pilot"); no baseline was approved |
| UI-08 owner and staff rollout | approved 29 November 2026 ("Approve UI-08"); no baseline was approved |
| UI-09 driver rollout | approved 2 December 2026 ("Approve UI-09"); no baseline was approved |
| UI-10 light and dark | approved 2 December 2026 ("Approve UI-10"); no baseline was approved |
| UI-11 languages and accessibility | approved 3 December 2026 ("Approve UI-11"); no baseline was approved |
| Visual baselines | none created, none approved |
| iOS | unverified |

## UI-03 to UI-07 pilot · 29 November 2026

Same emulator, isolation method and synthetic database as above. The served bundle was checked each time Metro started and named only `10.0.2.2:8047`. The 0.5 s watch recorded no emulator connection to 8000, 8001 or 3306 while it ran. The last two short restarts (retaking Hindi shots and signing out) had no watch; only the bundle address was checked. `backend/` was not edited by this work; other sessions edited it during the day, and the isolated API ran the working tree.

### Commands (final code)

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 16 suites, **409 passed** (baseline 386) |
| `npx --no-install expo install --check` | dependencies up to date |
| `expo-doctor` | not run: it is not installed locally |

New tests: the real Expo Router with stand-in screens (trip from Home, partner chain, deep links, href resolution, company switch); empty draft, repeated Save, identity change drops the guard, cancel only from the sheet once, driver sees no freight, party or names, driver and owner dashboard actions; transfer labels. `jest.setup.js` replaces Reanimated and haptics, so motion itself is not tested.

### Observed on Android

| Check | Result | Evidence in `evidence/ui-07/` |
|---|---|---|
| Light and dark, English, final code | pilot screens captured | `final/`, `compare/` |
| Trip opened from Home, then Trips tab | list shown | 020, 030 |
| More → Partners → partner → back, back | returns to More | scripted run; 070, 071 |
| Masters, Settings, language, appearance, profile back chains | correct | 072–076 |
| Unsaved form: hardware and header back | asks; discard leaves; untouched form leaves at once | 054 |
| Blank draft; vehicle without driver; server refusal | question; message at the button; message at the button | 051, 055, 059 |
| Triple tap on Save (new trip) | one row added | database count 11 → 12 |
| Triple tap on advance confirmation | one row added | database count 2 → 3 |
| Cancel and add-load sheets, date picker | open and close; nothing sent | 036–040 |
| Company switch with a detail screen open | back leaves the app; no earlier screen | 082, 083 |
| Session revoked while a form had input | "Session ended" at once; back leaves the app; nothing saved | 191, 192 |
| Logout, then back | stays out | scripted run |
| Gujarati and Hindi, light | pilot screens | 111–116 |
| Gujarati and Hindi, 360×640 dp, font 1.3 | labels complete after the fix below | 120–126, 130–138 |
| Animations switched off | forms and sheets work | 150, 151 |
| Driver | no money figures; Accounts, Masters, Partners refused; tabs Home, Trips, Profile | 170–178 |
| Offline and server stopped | banner under the header; header and back stay; save refused offline | 180–185 |

Numbered shots were taken while fixing; some show an earlier state of a screen. `final/` and `compare/` show the final code, except that the Hindi small-screen set was also retaken at the end.

### Defects found on the device and fixed

| Defect | Fix |
|---|---|
| Hindi and Gujarati short labels lost the last word or conjunct (for example "Log out" showed half) | full-width button text, single-line badges and chips; probe in 140 |
| Every card shadow cost about one frame in five | native elevation on Android |
| Success message never appeared | toast host mounted, placed under the header |
| Lock and shield icons drew as blobs | line icons are stroked |
| A button stayed announced as busy | busy state always sent |
| Status badge sat high in rows; tab indicator on a non-tab route; back button on Login | corrected |

Found by tests before the device: dismissing only once after a company switch left the earlier company's screen in history.

### Scroll frames, 8 swipes per run

| Screen | Before the shadow fix | Final: janky, p50, p90 (two runs) |
|---|---|---|
| Accounts home | 19–24% janky | 1.55% / 1.59%, 22 / 21 ms, 25 / 23 ms |
| Trips | 14–18% | 2.86% / 1.11%, 20 / 17 ms, 23 / 17 ms |
| Home | 8% | 2.33% / 1.75%, 20 / 17 ms, 23 / 17 ms |
| More | 13% | 1.66% / 0.55%, 20 / 17 ms, 22 / 17 ms |

Audit baseline: 1.1% janky, p90 18–21 ms. Development build in Expo Go on an emulator; not a release or low-end measurement. Memory (PSS) read about 494 MB against 445 MB before, one sample each.

### Not verified

- iOS, including the frosted tab bar, inline date picker and swipe-back guard.
- Physical or low-end Android, Android below 12 (blur fallback), release build.
- Whether the Android hero panel is really blurring: it renders as intended, but blur and the translucent fill were not told apart by eye.
- Haptics (an emulator cannot be felt), TalkBack, switch access.
- Sending a trip start, complete, verify, cancel, assign or load from the device (cancel is covered by a test).
- Diesel, expense, master and accounting saves with the new guard on the device; the accounting transfer flow is covered by the existing tests.
- Pull to refresh, attachments, camera, dark theme in Hindi and Gujarati, staff screens after the redesign.
- Hindi and Gujarati wording needs a native reader.

### Cleanup

Emulator settings match the values recorded before the first session. The app is signed out; access-token count in the disposable database was 0. Expo Go is stopped. Metro 8082, API 8047 and MySQL 33417 are stopped. The developer's Metro on 8081 was left running: restart it before use, because packages changed.

## UI-08 owner and staff rollout · 29 November 2026

Same emulator, isolation method and disposable synthetic database. The served bundle named only `10.0.2.2:8047`. A 0.5 s watch ran for the whole session and recorded no emulator connection to 8000, 8001 or 3306. The isolated API ran the working tree, which includes other sessions' uncommitted backend changes.

### Commands (final code)

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 17 suites, **421 passed** |
| `npx --no-install expo install --check` | dependencies up to date |

New tests (`tests/rolloutScreens.test.tsx`, 12): worded vehicle values; unassign only after the second tap, once; driver sees no management actions and asks for no name list; edit form offers no clear for a stored date; missing field named; one request for repeated taps with the same body; diesel names for owner and none for driver; accounts destinations by permission; staff verification list only with trip management.

### Observed on Android

| Check | Result | Evidence in `evidence/ui-08/` |
|---|---|---|
| Owner screens, light, English | captured | 010–087 |
| Assign a driver, then unassign with three quick taps | one assignment row, ended once | 020–027 |
| Documents sheet, system file picker | opens and closes; nothing uploaded | 030, 032 |
| Typed partnership value, close sheet, leave screen | asks before discarding | 034–037 |
| Diesel save with three quick taps | database rows 3 → 4 | 150–152 |
| Offline save on a new party | message at the button; draft then asks before discard | 160, 161 |
| Party ledger with a party chosen | summary and empty list | 077 |
| Staff | verification list of 2 trips; accounts and fleet | 170–174 |
| Driver | own profile without salary; Accounts, ledger and Parties refused; another vehicle refused; no management actions | 180–191 |
| Gujarati, light | selected screens | 100–106 |
| Hindi, 360×640 dp, font 1.3 | selected screens and sheets | 120–130 |
| Dark, English | selected screens | 140–146 |

Gujarati captures 100–106 were taken before the "Owned" wording fix, and Hindi 121, 122 and 124–126 before list text was allowed a third line. A file-picker capture was deleted: it listed files in the emulator's Downloads folder that look like personal documents.

### Found and fixed during the checks

| Defect | Fix |
|---|---|
| Summary card without artwork looked boxed | white text on the gradient, as in the reference |
| Document download button collapsed and stretched its row | text row action |
| Long pump name cut off in Hindi at large text | own lines; list text may wrap to three |
| Ledger date fields labelled "Planned start/end" | "From date", "To date" |
| Restricted screen had no way back | "Go back" when there is history |
| Hindi and Gujarati "Owned" read "Ownership" | corrected |

### Not verified

- iOS, a physical or low-end phone, release build, TalkBack, haptics.
- Scroll frames were not measured again.
- On the device: uploading or downloading a document, saving a partnership, pump rate or driver login, archive and restore, expense save, FASTag actions.
- A driver with an assigned vehicle (the test driver had none).
- Dark theme in Hindi and Gujarati; not every rebuilt screen was captured in each language.
- Hindi and Gujarati wording needs a native reader.

### Cleanup

Signed out; access-token count in the disposable database was 0. Screen size, density, font scale, airplane mode, theme choice, language (English) and the developer button restored; Expo Go stopped. Metro 8082, API 8047, MySQL 33417 and the watch are stopped. The developer's 8000 and 8081 were left running.

## UI-09 driver rollout · 29 November 2026

Same emulator, isolation method and disposable synthetic database. The served bundle named only `10.0.2.2:8047`. The 0.5 s watch ran for the whole device session and recorded no emulator connection to 8000, 8001 or 3306. For the checks, one synthetic vehicle was assigned to the synthetic driver through the isolated API.

### Commands (final code)

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 18 suites, **432 passed** |

No dependency changed. New tests (`tests/driverScreens.test.tsx`): driver home with a running, next or no trip, with no money reads; expense trip filled only for exactly one running trip; refresh after a trip change; no advance or report sections; single vehicle pre-selected and unguarded, none with two; category shortcut and unchanged request body; receipt preview, cancel and remove. The upload request itself is replaced in tests, so they do not cover U-01.

### Observed on Android (driver)

| Check | Result | Evidence in `evidence/ui-09/` |
|---|---|---|
| Home, trip, completion sheet, entry forms | captured | 200–212 |
| Receipt chosen (a synthetic image made for the test) | preview shown | 213 |
| Save expense with that receipt | **failed**, "Network request failed", nothing saved (U-01) | 214–216 |
| Same expense after removing the file, three quick taps | expenses 2 → 3 | 217, 218 |
| Diesel with pre-selected vehicle, three quick taps | entries 4 → 5, no trip attached | 220, 221 |
| Complete a trip, three quick taps | completed; one history row | 222, 223 |
| Home after completion | **stale**, fixed during the check | 224 |
| Start a trip (Gujarati), three quick taps; home afterwards | one history row; home shows the new current trip | 230–234 |
| Lists and profile | captured | 225–228 |
| Gujarati; Hindi at 360×640 dp, font 1.3; dark | selected screens | 230–244, 250–253 |

### Server access check (S-01)

Signed in to the isolated API as the synthetic driver (assigned trips only). For a trip of another driver: trip, status history, round-trip report and advances returned 403; the mileage preview returned **200** with that trip's vehicle ID and mileage fields (empty in this data). The mileage result endpoint uses the same check (source only). The driver's vehicle list and dropdown list were correctly limited.

### Not verified

- iOS, a physical or low-end phone, release build, TalkBack, haptics, scroll frames.
- Any successful upload.
- A driver with two vehicles or two running trips on the device (tests only).
- Hindi and Gujarati wording needs a native reader. Server category names appear in English in all languages.

### Cleanup

Signed out; access-token count 0. Screen size, density, font scale, theme choice, language (English) and the developer button restored; the synthetic image removed from the emulator; Expo Go stopped. Metro 8082, API 8047, MySQL 33417 and the watch are stopped.

## Upload fix (U-01) · 29 November 2026

Same emulator, isolation and synthetic data. The served bundle named only `10.0.2.2:8047`; the 0.5 s watch recorded no emulator connection to 8000, 8001 or 3306. Only files made for the test were chosen.

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 19 suites, **437 passed** |

New tests: the form passes Expo's own multipart converter with name, type, bytes and fields; the old shape is refused; an unreadable file fails the send; the picker asks Android for the original file; a lost answer after a receipt upload never creates a second expense.

| On Android, Expo Go | Result | Evidence in `evidence/ui-09/` |
|---|---|---|
| First fix (send bytes only) | still failed: no read permission for the picker's cache copy (seen through a temporary log line, removed afterwards) | — |
| Driver expense with receipt | attachment stored, byte-identical; first save refused by the server because the trip's vehicle is not the driver's assigned vehicle; saved once on a matching trip, with the receipt | 260–262 |
| Driver diesel with receipt, three quick taps | one entry with the receipt; file byte-identical | 263, 264 |
| Owner vehicle document, three quick taps | one document; file byte-identical; listed | 265–267 |
| Owner FASTag statement (76-byte synthetic CSV) | one import, byte-identical, status `inspected`, financial posting blocked | 268 |

Not verified: iOS (it still takes a cache copy), an installed development or release build, downloading or sharing an attachment, files near the server's size limit (the whole file is now read into memory when sent).

Still true: if the answer to a save is lost after a receipt upload, a retry uploads again and the app asks you to check the records before saving, instead of creating a second entry (correction A2 owns reusing the upload). A refused save leaves its uploaded file on the server. The statement list shows the status word `inspected` untranslated.

Seen once and not reproduced: a driver logout during these checks ended on "Session ended" instead of the login screen (no token remained). Three further driver logouts and one owner logout went to login. The test script had also typed into a screen without a field around that time, which opened the developer performance panel.

Cleanup: signed out, access-token count 0; synthetic files removed from the emulator; developer button restored; Expo Go, Metro 8082, API 8047, MySQL 33417 and the watch stopped.

## UI-10 light and dark · 2 December 2026

The scratch folder had been cleared, so a new disposable database was created, migrated and seeded with synthetic data behind the isolation harness. The served bundle named only `10.0.2.2:8047`; the 0.5 s watch recorded no emulator connection to 8000, 8001 or 3306.

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 20 suites, **451 passed** |
| `npx --no-install expo install --check` | reports newer patch releases of `expo`, `expo-file-system`, `expo-router`; not updated |

New test `tests/theme.test.ts` (14): text, muted, link, success, warning and error colours keep 4.5:1 on page, card and soft fill in both themes; white keeps 4.5:1 on filled buttons and the hero gradient. It computes tokens only.

| On Android, Expo Go | Evidence in `evidence/ui-10/` |
|---|---|
| 45 owner screens, light and dark, English | `l-*`, `d-*` |
| 11 driver screens, light and dark | `l-drv-*`, `d-drv-*` |
| Dark: selector, date dialog, keyboard, documents sheet, confirmation, logout, offline banner, error state, login, trip sheet, success message | `d-o*` |
| Theme choice System, Light and Dark, with the phone switched between light and dark: all seven changes showed the expected page colour | pixel read, no image |

The captures were taken after the colour fixes; only the driver home was re-captured after its button change.

Not verified: iOS, an installed build, a physical phone; staff screens in this pass; Hindi and Gujarati in this pass; trip cancel and verify sheets, unassign step and skeleton loading in dark; pull-to-refresh colours were not seen.

Cleanup: signed out, access-token count 0; emulator settings match those recorded before the session; Expo Go, Metro 8082, API 8047, MySQL 33417 and the watch stopped.

## UI-11 languages and accessibility · 3 December 2026

Same disposable synthetic database and isolation. The served bundle named only `10.0.2.2:8047`; the 0.5 s watch recorded no emulator connection to 8000, 8001 or 3306.

| Command in `mobile/` | Result |
|---|---|
| `npx --no-install tsc --noEmit` | exit 0 |
| `npx --no-install eslint . --max-warnings 0` | exit 0 |
| `npx --no-install jest --ci --watchman=false` | 22 suites, **456 passed** |

New tests: Hindi and Gujarati have every key with the same placeholders and are written in their script apart from listed names, codes and formats; the permission list renders once with no active company.

| On Android, Expo Go | Evidence in `evidence/ui-11/` |
|---|---|
| Owner screens, Hindi and Gujarati, 360×640 dp, font 1.3 | `hi-*`, `gu-*` |
| Driver screens, both languages | `hi-drv-*`, `gu-drv-*` |
| Driver, Gujarati, font 2.0 | `max-*` |
| Accounting list opened by a cold-start link after the crash fix | `cold-chart.png`: no crash |

The screen reader check read the accessibility tree: it looked for clickable controls with no name and for controls under 48 dp. Smaller values left in the walk were rows cut off by scrolling. The Gujarati owner walk ran after the footer and filter fixes; the Hindi owner walk ran before them.

Not verified: TalkBack itself (reading order, announcements, focus), switch access, iOS, a physical phone, staff screens, keyboard overlap, and sheets or dialogs in these languages beyond the trip completion sheet.

Cleanup: signed out, access-token count 0; screen size, font scale and other emulator settings restored; Expo Go, Metro 8082, API 8047, MySQL 33417 and the watch stopped. The Expo Go developer button, hidden for the captures, was turned back on afterwards.

## Template for later phases

For each modified screen: route and screen ID · reference light and dark · before · after · comparison · corrected differences · intentional differences · themes · languages · sizes and font scale · reduced motion · back behaviour · request-count and double-submit check · frame times · status PASS, PARTIAL, FAIL or REFERENCE_MISSING · human approval.
