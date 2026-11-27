# Audit A — mobile code quality

27 November 2026 • read-only. Detailed evidence and fixes are in `MASTER_ISSUE_REGISTER.md`.

## Static gates (run in this audit, from `mobile/`)

| Command | Result | Duration |
|---|---|---|
| `npx tsc --noEmit` | Exit 0 | 1 m 45 s |
| `npx eslint . --max-warnings 0` | Exit 0 | 1 m 49 s |
| `npx jest --ci` | Exit 0 — 6 suites, 46 tests passed, 0 snapshots | 42 s (Jest reported 29.1 s) |
| `npx expo-doctor` | Exit 0 — 20/20 checks passed | 52 s |

`npx expo-doctor` downloaded `expo-doctor@1.21.9` into the npx cache. It was not added to the project, and no lockfile changed.

The gates pass because TypeScript is satisfied with `Record<string, unknown>` everywhere, and the tests exercise helpers rather than screens. They do not indicate screen correctness.

## Size and structure

| File | Lines | Concern |
|---|---:|---|
| `src/features/masters/MasterDetail.tsx` | 534 | Eight inner components with local primitive copies (A-ARCH-01, A-ARCH-02) |
| `src/features/operations/TripDetail.tsx` | 432 | Seven workflows in one screen; 18 `useState` hooks (A-ARCH-01) |
| `src/features/masters/catalog.ts` | 416 | Declarative config; acceptable |
| `src/features/home/OwnerDashboard.tsx` | 312 | Acceptable size; hex literals (A-ARCH-02) |
| `src/features/accounting/EntryForm.tsx` | 299 | 18 operation kinds in one component behind `kind ===` chains (A-ARCH-01) |
| `src/i18n/resources.ts` | 1,521 | One file for three locales; key parity tested. Split per feature for maintainability (low priority) |

## Findings by category

| Category | Confirmed findings | Issue IDs |
|---|---|---|
| Unsafe side effects | No cache clear on identity change; quarantine before membership select | A-SEC-01, A-FUNC-05 |
| Missing error handling | Eight unhandled promise chains; six master mutations with no error output; 401s hidden | A-FUNC-03, A-FUNC-04, A-SEC-02 |
| Missing loading handling | `MasterDetail` and `MasterForm` loading states render without a background or safe area (`MasterDetail.tsx:70`, `MasterForm.tsx:84`) | A-ARCH-02 |
| Controls that do nothing | FASTag row button without handler (`MasterDetail.tsx:264`); recharge wallet field ignored (`EntryForm.tsx:225` vs `:121`); profile password, devices, notifications and help (notices only, labelled unavailable) | A-FUNC-03, A-FIN-01 |
| Duplicate-write risk | Unguarded approve, accrue and import; missing idempotency on account creation and lifecycle | A-FIN-03, A-FUNC-06 |
| Hardcoded values | `payment_mode: 'cash'`, `funding_source: 'wallet'`, `provider_name: 'Manual'`, `Asia/Kolkata`, hex colors in four feature files | A-FIN-06, A-UI-02, A-ARCH-02 |
| Hardcoded labels | No English literals in JSX found. Raw enum codes and raw report keys are rendered | A-I18N-01 |
| Wrong copy | Five misused keys | A-I18N-02 |
| Response mismatch risk | Untyped reads through `textOf`; `as T` cast; `collectionOf` drops rows whose `id` is not a number (`masters/contract.ts:101-110`) | A-ARCH-03 |
| Unsafe casts | Three `as unknown as ClassifiedError`; blind `as ClassifiedError` on any error | A-CQ-02 |
| Dead code | `ModuleScreen`, `homeSegment`, `assertSecureProductionUrl`, `closeAppDatabase`, `enqueuePending`, the hidden `finance` placeholder, and eight helpers used only by tests | A-CQ-01 |
| Duplication | Header, back tile, `Action`, `ChoiceRow` and `tile` reimplemented in three master files; `masters-dropdowns` fetched with two different keys | A-ARCH-02, A-SEC-01 |
| Inefficiency | Up to 10 list requests to open one supporting master; request per keystroke on settlement | A-FUNC-08, A-FUNC-11 |
| Accessibility | Touch targets use `touchTarget` (48) consistently. Chip rows have no group label (`EntryForm.tsx:220-227`, `TripDetail.tsx:252-253`). Icon-only tiles have labels on back buttons. Screen reader, text scaling and reduced motion are not verified natively | A-UI-01 |
| Forms | React Hook Form and Zod only on login; other forms use hand validation of required fields; dates as free text | A-ARCH-04, A-UI-01 |

## What is good and should be kept

- Decimal strings are preserved end to end, and `formatInr` never converts to a number (`utils/money.ts`).
- Error classification is centralized and distinguishes subscription, forbidden, validation, offline and timeout (`api/errors.ts`).
- Permission checks use server permission strings, not role names alone, and financial menus are built from them (`AccountsHome.tsx:65-81`).
- Policy blockers are encoded as closed flags and are not silently enabled (`accounting/contract.ts:34-40,75-77`).
- Pending rows are quarantined with `UPDATE`, never deleted.
- Tokens stay in SecureStore and never touch SQLite or logs. No `console.*` calls were found in `src/`.
- The client does not calculate 900 or 1400 compensation amounts; quotes come from the server.
