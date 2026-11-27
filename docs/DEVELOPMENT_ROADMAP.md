# TransportPro — Development roadmap

Prompt 01 (Laravel API + Super Admin). One phase at a time; stop at each gate.  
Prompt 02 (mobile) starts after relevant API phases and mobile handoff docs.

## Revised sequence

| Phase | Focus | Gate |
|-------|-------|------|
| **0–5** | Foundation through offline sync | Done |
| **4A–4G.1** | Accounting through Cash Credit / import | Done |
| **5** | Offline sync backend + contracts | Done |
| **6** | SaaS subscription and billing | **Done (gate)** |
| **6.1** | GPS tracking backend | Done — see `GPS_TRACKING_ARCHITECTURE.md`; mobile E2E = prompt 02 |
| **6.2A** | FASTag multi-bank manual foundation | Done — see `FASTAG_INTEGRATION_REQUIREMENTS.md` |
| **6.2B** | FASTag statement import / sync / reconcile | Done — `PHASE_6_2B_IMPLEMENTATION_PLAN.md` |
| **6.3** | Trip fuel mileage / vehicle performance | Done (gate) — `TRIP_FUEL_MILEAGE.md` |
| **6.2C** | Optional live bank APIs | Proposed — `PHASE_6_2C_IMPLEMENTATION_PLAN.md` (needs B-FASTAG-01) |
| **UI V2.2 handoff** | Screen specs, screen-to-API mapping, components, l10n, feature availability | Done (gate) — `UI_KIT_V2_2_REQUIREMENTS.md`; no PNGs generated |
| **7-PRE** | OpenAPI completeness (388 operations, ADR-048) | Done (gate) — `API_OPENAPI_COVERAGE_REPORT.md` |
| **7** | Super Admin foundation | Done (gate) — `docs/SUPER_ADMIN_FRONTEND_ARCHITECTURE.md` |
| **8A** | Plans, versions, feature catalog | Done (gate) — `docs/PHASE_8_IMPLEMENTATION_PLAN.md` |
| **8A.2** | Super Admin visual structure and design freeze | Complete for light 1440×900 baselines — `docs/UI_DESIGN_FREEZE.md` |
| **8B** | Subscriptions, billing, audit | At approval gate — `docs/PHASE_8B_IMPLEMENTATION_PLAN.md` |
| **8C** | Platform dashboard and subscription reads | At approval gate — `docs/PHASE_8C_IMPLEMENTATION_PLAN.md` |
| **9** | Release readiness + mobile handoff | Honest blockers |

## Current position

**UI Kit V2.2 handoff complete (gate)** — after Phase 6.3. No V2.2 PNGs exist yet. Phase 8A.2 light baselines stay approved. Phase 8C platform reads shipped on OpenAPI 0.19.4. Phase 9 mobile reads are at the approval gate on OpenAPI 0.19.5 (ADR-053). Mobile Phase 1, Mobile Phase 2, Mobile Phase 3, and Mobile Phase 4 are in `mobile/` and are at their human approval gates. Native visual approval is pending. Eleven signed-in Super Admin screenshot candidates remain unapproved. Mobile Phase 5 is at its human approval gate. Encrypted offline storage is not verified in Expo Go. Do not start Mobile Phase 6, GPS, live providers, partner distribution posting, or monthly closing.

Preserve V2.1 design kits and accounting blockers B-19–B-22 plus SaaS commercial blockers B-SaaS-01–05.
