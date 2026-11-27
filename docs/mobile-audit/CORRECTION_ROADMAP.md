# Mobile correction roadmap — after Audit A

27 November 2026 • Audit A approved as the basis for targeted corrections. **Correction A1 executed 27 November 2026** (`CORRECTION_A1_IDENTITY_SECURITY.md`). **Correction A1.2 navigation executed the same day** (`CORRECTION_A1_2_NAVIGATION.md`) and is at the human approval gate. A2 has not started.

This roadmap builds on `docs/MOBILE_CORRECTION_ROADMAP.md`, which stays unchanged, and maps its six steps to Audit A issue IDs. **Recommendation: targeted correction plus a bounded refactor of the financial entry and trip detail screens. Do not rewrite the app.** The root causes sit in a small number of shared paths: session boundary, query keys, mutation handling and entity selection. Fixing those paths closes most issues across all modules.

## Proposed batches

| Batch | Issue IDs | Scope | Depends on | Exit evidence |
|---|---|---|---|---|
| **A1 Identity boundary** | A-SEC-01, A-SEC-02, A-FUNC-05, A-SEC-06, A-OFF-03 (quarantine reactivation only) | One session-end and company-switch path; query key factory with user and company; detail screens gate on error; in-app company switch | None | **Done.** A-SEC-01 **VERIFIED** in A1.1. |
| **A1.2 Navigation** | A-NAV-01 | Hidden-tab redirect and the profile logout bar. No permission bypass | A1 | **At the approval gate.** Native matrix in `NATIVE_NAVIGATION_MATRIX.md`. |
| **A2 Mutation safety** | A-FIN-03, A-FUNC-06, A-FUNC-04, A-FUNC-03, A-SEC-05 | Shared mutation hook (in-flight disable, stable key per intent, error display); attachment reuse on retry; `expo-crypto` UUIDs (needs `npx expo install` approval) | A1 key factory | Double-tap and lost-response tests (TEST-01) |
| **A3 Financial forms refactor** | A-FIN-01, A-FIN-02, A-FIN-04, A-FIN-05, A-FIN-06, A-ARCH-01 (EntryForm), A-ARCH-03 (financial endpoints first) | One typed form per operation; entity pickers; explicit interest mode; full confirmation; typed or parsed responses | A2; list endpoints for each target (log gaps in `MOBILE_API_BLOCKERS.md`) | Request-capture tests; Audit D reconciliation |
| **A4 Trip workflow** | A-FUNC-01, A-FUNC-02, A-FUNC-09, A-FUNC-11, A-FUNC-12, A-ARCH-01 (TripDetail) | Party per load; trip and load pickers prefilled from context; role-correct load form and driver routes; split TripDetail | A2; owner decision on ADR-033 driver freight echo | TEST-05 scenario; Audit C journey |
| **A5 Masters and lists** | A-FUNC-07, A-FUNC-08, A-FUNC-10, A-SEC-04, A-ARCH-02, A-ARCH-05, A-CQ-01, A-CQ-02 | Null on clear; no list scan; paged account lists and statement rows; deep driver strip; shared header and button; move route logic; remove dead code | A1 | Mounted tests; Audit B screenshots |
| **B Reference UI** | A-I18N-01, A-I18N-02, A-UI-01, A-UI-02, A-ARCH-04 | Enum translations; date and searchable select components; Lottie loaders and motion; form validation | A-ENV-01 resolved; Audit B approval | Per-screen light/dark screenshots, human approval |
| **Env** | A-ENV-01, A-SEC-03 | JDK supported by SDK 58, `JAVA_HOME` and `ANDROID_HOME`, an AVD, `expo-dev-client`, dev profile; wire HTTPS assertion | Explicit approval to install software | `adb devices` lists a device; app launches |
| **5.1** | A-OFF-01, A-OFF-02, A-OFF-03 (rest), TEST-03 | Keyed SQLCipher, transport, airplane-mode proof | Env; Recovery acceptance | Phase 5.1 gate evidence |

Recommended order: **A1 (done) → A1.2 (at the gate) → A2 → A3 and A4 (in parallel) → A5**. **Do not start A2 until the human approves A1.2.**

## Decisions needed from the owner

1. Approve installing the Android toolchain (Env batch). Audit A did not install anything.
2. Confirm ADR-033 driver load freight and weight entry and echo (carried over from the previous roadmap).
3. Confirm whether a driver may list the drivers master at all, or only see their own profile (A-SEC-04).
4. Confirm whether trip advances may be paid other than cash, and which FASTag funding sources are allowed (A-FIN-06).

## Audit B readiness

**Not ready for native screenshot work.** Audit B can start its document-only parts (inventory of the 176 screen specifications against routes, and V2.1 PNG inspection) without a device. Screenshot comparison, accessibility, text scaling and keyboard checks need A-ENV-01 resolved first. A1 and A2 should land before screenshots, so that screens are not captured in states that will change.
