# UI Kit V2.2 — Requirements (handoff)

**Status:** Requirements and specifications only. No ReactJS / React Native code. No new PNG design assets were generated. V2.1 kits remain read-only.
**Backend baseline:** Phase 6.3 gate — 247 tests / 1636 assertions, Pint PASS, PHPStan 0, OpenAPI 0.18.0, ADR-047.

## 1. Purpose

V2.2 is a **supplement** to V2.1. It specifies new and updated screens for backend capability delivered in Phases 4E–6.3 (Cash Credit, driver compensation, advances, vehicle expenses, multi-bank FASTag, statement import/reconciliation, trip fuel mileage) and the Super Admin surfaces needed to administer platform-level integrations and feature availability.

## 2. Documents in this handoff

| Document | Contents |
|----------|----------|
| `docs/UI_KIT_V2_2_REQUIREMENTS.md` | This file — scope, preservation rules, safeguards, design brief |
| `docs/MOBILE_SCREEN_INVENTORY_V2_2.md` | 43 mobile entries (29 new, 14 updated), dedupe log, missing assets |
| `docs/SUPER_ADMIN_SCREEN_INVENTORY_V2_2.md` | 10 Super Admin entries (6 new, 4 updated), readiness |
| `docs/SCREEN_API_MAPPING_V2_2.md` | Per-screen endpoints, fields, permissions, entitlements, offline, states, validation, theme, l10n, blocked actions; contract gaps |
| `docs/UI_COMPONENT_INVENTORY_V2_2.md` | Reusable components required |
| `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md` | Key namespaces and EN/HI/GU glossary |
| `docs/FRONTEND_FEATURE_AVAILABILITY.md` | Feature codes → UI treatment |
| `docs/UI_V2_2_SCREEN_INVENTORY.json` | Machine-readable inventory (53 entries) |
| `docs/PHASE_7_IMPLEMENTATION_PLAN.md` | Updated Super Admin plan |

## 3. Preserved from V2.1 (unchanged)

- Premium blue design system and tokens (`TransportPro_*_UI_V2_1/design-tokens.json`; `docs/DESIGN_SYSTEM_V2_1.md`).
- Light, Dark and System themes on every screen.
- English, Hindi, Gujarati; no hardcoded UI text.
- Typography (Inter, Noto Sans Gujarati, Noto Sans Devanagari) and spacing scale.
- Premium 3D module icons (PNG/WebP) and SVG functional icons — 68 icon sets in each kit's `assets/icons/`.
- Responsive Super Admin layouts (desktop/tablet/mobile widths).
- Existing mobile bottom navigation and role-based workflows (owner, staff, driver).
- Loading assets in `assets/loading/` and existing state screens (empty, error, success, access denied, period locked, loading, offline).

No V2.1 file was modified, regenerated or overwritten.

## 4. Inventory summary

| App | V2.1 | New | Updated | Final |
|-----|-----:|----:|--------:|------:|
| Mobile | 147 | 29 | 14 | **176** |
| Super Admin | 76 | 6 | 4 | **82** |

## 5. Mandatory UI safeguards

| # | Safeguard | Where enforced in spec |
|---|-----------|------------------------|
| 1 | Manual FASTag works without bank connections | FT-01, FT-02, FT-05, FT-07 header copy |
| 2 | Live FASTag automatic sync remains **planned** | FT-07/FT-08 blocked actions; `FRONTEND_FEATURE_AVAILABILITY.md` |
| 3 | Synthetic providers never appear as live bank connections | FT-07 badge + non-production only; SA22-04 derived class |
| 4 | Calculated wallet balance ≠ verified provider balance | FT-01, FT-15 two separate figures |
| 5 | Unknown balances never display as zero | Global money rule; FT-02, FT-15, FM-05 |
| 6 | Actual and estimated mileage remain distinct | FM-05, FM-06, FM-07 (separate cards, chips, chart styles) |
| 7 | GPS distance differs from odometer distance | FM-05, FM-06 separate rows/columns |
| 8 | Pending offline operations remain recoverable | SH-01; global offline rule |
| 9 | Financial approval and posting permissions separate | VE-01/VE-02, DC-03, DA-01/DA-02, FT-14 |
| 10 | Live payment gateway disabled | SH-02, SA22-10 |
| 11 | Accounting, GPS, SaaS, FASTag blockers preserved | Blocker IDs on every affected screen (JSON `blockers`) |

Additional rules carried from backend contracts:
- Drivers never see freight totals, profit, party/pump balances, other vehicles, or other drivers' data. Mileage driver variant hides purchased amount and cost/KM.
- Mileage method picker has **no default** (B-MILE-01). Completion is never blocked by missing fuel evidence.
- Only the Phase 5 sync allowlist may queue offline; all other writes are online-only.
- Consumed litres never imply an expense; "Purchased fuel cost per KM" is always labelled *purchased*.

## 6. Design brief for V2.2 assets (for a future design pass)

When a designer produces V2.2 PNGs:

1. Output folders: `TransportPro_Mobile_UI_V2_2/` and `TransportPro_Super_Admin_UI_V2_2/` mirroring V2.1 structure (`screens/…/{light,dark}/`, `screen-inventory.csv`, `design-tokens.json` copied unchanged).
2. Draw only the 29 new mobile + 6 new Super Admin screens (plus 2 mobile driver variants). Updated screens: annotate deltas over V2.1 PNGs rather than redraw.
3. Use only V2.1 tokens and icon sets. If a new module icon is required (candidates: cash credit, tank/fuel gauge, mileage gauge, reconciliation), add it as a new file — do not alter existing icons.
4. Required visual vocabulary: Actual vs Estimated chip pair; Calculated vs Verified balance pair; Odometer vs GPS distance pair; Planned / Synthetic / Live badge trio; Unknown value placeholder; "Pending sync" chip.
5. All sample amounts and litres illustrative; label kit README accordingly.

Until those assets exist, frontend work uses V2.1 nearest references listed per screen.

## 7. Remaining client decisions affecting UI

| ID | Decision | UI impact |
|----|----------|-----------|
| B-MILE-01 | Preferred fuel measurement method | Method picker stays without default |
| B-MILE-02 | Cross-month fuel allocation | Period report keeps "completed-trip period" banner |
| ~~B-05 / BR-11~~ | Resolved (ADR-071): driver visibility unchanged | Design-only earnings figure deferred, not a mandatory release requirement |
| B-11 | Historical advance settlement evidence | Settlement shows missing-evidence warning |
| B-19 | Cash Credit shared interest allocation | No allocation UI |
| B-20 | Online toll banking mechanism | Online toll is "recorded payment" only |
| B-21 | Insurance/road-tax recognition timing | Vehicle expense entry without amortisation |
| B-02 | FASTag difference P&L classification | Approve defaults to no journal |
| B-FASTAG-01/02/03 | Bank API access, packaging, real formats | Connections/sync planned; generic mapping only |
| B-GPS-01/02/03 | Retention, consent copy, map provider | SA22-09 blocked; GPS distance optional |
| B-SaaS-01–05 | Grace, live gateway, proration, repeat trial, downgrade | SA22-10 blocked; SH-02 no checkout |
