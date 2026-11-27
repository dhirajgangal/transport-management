# Audit A — mobile architecture

27 November 2026 • `mobile/` at `main` `424d8e1` • read-only source audit. Issue IDs refer to `MASTER_ISSUE_REGISTER.md`.

## Verdict

The app has a sound skeleton: Expo SDK 58 with Expo Router, TanStack Query, Zustand, a typed fetch client, SecureStore tokens, three locales, and light/dark tokens. Its role and permission checks are real, and decimal strings are preserved. Three problems run through every module, and each needs a shared fix rather than per-screen patches:

1. **Identity isolation stops at the token.** Query cache, keys, and session-end handling do not follow user or company changes (A-SEC-01, A-SEC-02, A-FUNC-05).
2. **Forms are untyped and ID-driven.** Records are read through `textOf`, targets are typed numbers, and writes have uneven idempotency and in-flight guards (A-ARCH-03, A-FIN-02, A-FIN-03, A-FUNC-02).
3. **Phase 5 is logic only.** No encrypted store, key or sync transport exists (A-OFF-01, A-OFF-02).

None of these needs a rewrite; they need a small set of shared building blocks (see `CORRECTION_ROADMAP.md`).

## Inventory

| Area | Path | Notes |
|---|---|---|
| Routes | `app/` — 83 route files | Root stack: index, login, language, companies, expired, offline, error, denied, subscription, subscription-restricted, theme. `(app)` tabs: home, vehicles, trips, accounts, more. Hidden tabs: drivers, diesel, expenses, parties, fuel, partners, masters, profile, finance. |
| Features | `src/features/` — 31 files | accounting (7), auth (2), documents (1), home (1), masters (6), modules (1, unused), operations (8), preferences (2), profile (1), session (1), subscription (1). |
| Components | `src/components/` — 23 files | Primitives exist (`AppButton`, `AppInput`, `AppCard`, `ConfirmationDialog`, states), but feature screens often bypass them (A-ARCH-02). |
| API | `src/api/` — 6 files | `client.ts` typed fetch with timeout, `X-Company-Id`, `Idempotency-Key`, error classification. `runtime.ts` is the singleton. Only one generated contract type is used (A-ARCH-03). |
| State | `src/stores/` — 3 Zustand stores | session, preference, connectivity. The query client is a module singleton in `app/_layout.tsx:26`. |
| Auth / session | `src/session/sessionFlow.ts`, `src/security/*` | Token in SecureStore (`tp.bearer`); no refresh token; revoke on logout is best-effort, then local cleanup. |
| Navigation guard | `src/navigation/{roles,shell}.ts`, `app/(app)/_layout.tsx` | Tab visibility by role; a redirect to login when there is no active membership. Hidden tabs stay routable by path; each screen enforces its own permission check. |
| Localization | `src/i18n/` | One 1,521-line `resources.ts` with `en`, `hi`, `gu`. Key parity is tested (`tests/masters.test.ts:17`). No hardcoded English JSX labels found; API enum codes leak instead (A-I18N-01). |
| Theme | `src/theme/` | Tokens match AGENTS.md; light, dark and system resolved. Hex literals leak into features (A-ARCH-02). |
| Attachments | `src/features/documents/privateFile.ts` | Authorized download into cache as `attachment-<id>`, deleted on logout and company switch. Upload via `FormData`. No pending attachment queue. |
| SQLite | `src/database/*` | Schema v1 with user/company columns and a quarantine flag. Plaintext. Opened at launch (A-OFF-03). |
| Sync | `src/sync/*` | Protocol helpers and a status function only. No transport (A-OFF-02). |
| Tests | `tests/` — 6 files, 46 tests | Logic and utility only (A-TEST-01). |
| Native config | `app.json` | Placeholders `com.transportpro.mobile`; no `eas.json`, dev client or SQLCipher config. |

## Data flow

The data path is: screen, then `useQuery` or `useMutation`, then `api.request`, then `fetch`. The headers are `Authorization: Bearer <SecureStore token>`, `X-Company-Id: <active membership company>`, and `Idempotency-Key` when supplied. Responses are unwrapped as `{ data, meta }`. Errors become `ClassifiedError`. Feature code reads fields with `textOf` and `asRecord`, and drivers get a client-side strip of restricted keys on trips, diesel lists and expense lists.

Authorization is layered as follows. The server is authoritative. On the client, tabs are role-based (`shell.ts:35-46`), and screens check membership permission strings (`operations/contract.ts:116-138`, `accounting/contract.ts`, `masters/contract.ts:44-46`, `EntryForm.tsx:286-299`). A driver who opens a hidden route by path is stopped by the screen check, not by the router. Exceptions are A-SEC-06 (statement, diesel detail, expense detail).

## Session and identity transitions

| Transition | Token | Company header | Query cache | Attachments | SQLite pending |
|---|---|---|---|---|---|
| Login | Stored | Set after membership select | **Not cleared** | — | Not reactivated (A-OFF-03) |
| Restore at launch | Read, probe `/me` | Set | n/a (fresh process) | — | — |
| 401 during use | **Kept** | Kept | Kept | — | — (A-SEC-02) |
| Company switch | Kept | Changed | **Not cleared** | Deleted | Other companies quarantined |
| Logout | Revoked (best effort), removed | Cleared | **Not cleared** | Deleted | Current company quarantined |

## Offline architecture as built

- **Encryption:** The `PRAGMA cipher_version` probe only; no key, no key storage, no rekey or migration (A-OFF-01). Expo Go returns no version, so all inserts are refused, which keeps ADR-054 intact today.
- **Persistence:** `enqueuePending` exists but nothing calls it; screens refuse every offline mutation (`mutationRefusedOffline`), so the app is online-only in practice.
- **Protocol:** Allowlist and online-only list mirror the backend enum by comment (`protocol.ts:1`). Ordering, acknowledgement mapping, cursor gating and the review-only rule for financial conflicts are pure functions. Device registration, bootstrap, pull, push, status lookup and attachment upload with `X-Sync-Device-Id` are absent.
- **Attachments:** The `pending_attachments` table exists, but there is no queue code. Bytes are never written to SQLite.
- **Quarantine:** The `UPDATE` with no `DELETE` rule is preserved. The reactivation lifecycle is incomplete (A-OFF-03).

## Android environment (observed, not changed)

Node v22.13.1, npm 10.9.2, Java 1.8.0_351, with `JAVA_HOME`, `ANDROID_HOME` and `ANDROID_SDK_ROOT` unset. The SDK at `%LOCALAPPDATA%\Android\Sdk` has android-36, build-tools 35.0.0 and 36.0.0, and the image `android-36/google_apis_playstore/x86_64`. No AVD exists, no device is attached, and `adb` and `maestro` are not on PATH. No emulator process was running. Basic launch and navigation could not be inspected (A-ENV-01).

## Architecture recommendations for Correction A

1. **Session boundary module.** One `endSession` and one `switchCompany` path that clears the query cache, aborts in-flight requests, deletes the attachment cache, quarantines or reactivates rows, and navigates. All 401s route there.
2. **Query key factory.** Keys built as `[userId, companyId, role, ...]`; lint for raw arrays.
3. **Typed feature API layer.** Generated types or a Zod parse per endpoint used by screens. This replaces `textOf` reads in financial screens first.
4. **Mutation hook.** One hook with in-flight disable, a stable idempotency key per intent that resets on payload change, offline refusal, and shared error display.
5. **Entity pickers.** Searchable select for vehicles, drivers, parties, pumps, payment accounts, wallets, loans, facilities, trips and loads. Free-typed IDs are removed.
6. **Split large screens** along these hooks: `TripDetail` sections, one form per financial kind, and `MasterDetail` panels.

Phase 5.1 work (key management, encrypted open, transport) stays a separate gate after A-ENV-01 is resolved.
