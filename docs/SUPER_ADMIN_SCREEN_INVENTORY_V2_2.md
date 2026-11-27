# Super Admin screen inventory — V2.2 (supplement to V2.1)

**Status:** Specification only. No PNG generated. V2.1 kit untouched.
**Machine-readable:** `docs/UI_V2_2_SCREEN_INVENTORY.json` (`app = "super_admin"`).
**API detail:** `docs/SCREEN_API_MAPPING_V2_2.md` § Super Admin.

## Verified V2.1 baseline

| Item | Verified count | Path |
|------|---------------:|------|
| Unique screens (`screen-inventory.csv`) | 76 | `TransportPro_Super_Admin_UI_V2_1/screen-inventory.csv` |
| Screen PNGs (light + dark) | 152 | `TransportPro_Super_Admin_UI_V2_1/screens/{light,dark}/` |
| Design boards | 8 | `TransportPro_Super_Admin_UI_V2_1/design-boards/` |

All V2.1 rows carry status "Concept; API readiness to verify". This V2.2 pass verifies readiness only for the screens listed below.

## Final count

| | Count |
|---|---:|
| V2.1 screens | 76 |
| V2.2 new | 6 |
| V2.2 updated | 4 |
| **Final unique Super Admin screens** | **82** |

## V2.2 screens

| ID | Kit ID | Change | API readiness | Navigation | V2.1 base / nearest |
|----|--------|--------|---------------|-----------|---------------------|
| SA22-01 | fastag-provider-catalog | New | **Blocked** — no platform endpoint | Integrations › FASTag providers | nearest `plans` |
| SA22-02 | fastag-provider-detail | New | **Blocked** | FASTag providers › Provider | nearest `entitlement-policy` |
| SA22-03 | feature-matrix | Updated | Ready (3 routes ⚠️ not in OpenAPI) | Billing › Feature matrix | `feature-matrix` |
| SA22-04 | feature-availability | New | Ready (⚠️ not in OpenAPI) | Billing › Feature availability | nearest `entitlement-policy` |
| SA22-05 | integration-health | New | **Partial** — `/health` only | Monitoring › Integrations | nearest `system-health` |
| SA22-06 | support-access | Updated | **Blocked** — no grant API | Support › Access grants | `support-access` |
| SA22-07 | support-access-request | Updated | **Blocked** | Support › Request | `support-access-request` |
| SA22-08 | support-access-audit | New | **Partial** — generic audit events | Support › Access audit | nearest `audit-logs` |
| SA22-09 | gps-retention-config | New | **Blocked** — env config, B-GPS-01 | Settings › GPS retention | nearest `gps-health` |
| SA22-10 | billing-settings | Updated | **Blocked** — env config, B-SaaS-02 | Settings › Billing | `billing-settings` |

## Deduplication

| Requested | Decision |
|-----------|----------|
| Payment provider configuration | Merged into updated `billing-settings` (SA22-10) instead of a new screen |
| Subscription feature configuration | Updated V2.1 `feature-matrix` (SA22-03) |
| Planned / synthetic / live availability | New SA22-04 (catalog-level, distinct from per-plan matrix) |
| Authorized support access and audit | V2.1 `support-access`, `support-access-request` updated; audit view SA22-08 new; V2.1 `support-access-revoke` and GPS support screens unchanged (still blocked) |
| GPS retention configuration | New SA22-09 (V2.1 `gps-health` is aggregate health, not policy) |

## Platform separation rules (all SA screens)

- No tenant ledgers, balances, journals, freight or profit values.
- No FASTag credentials, credential fingerprints, tag numbers or tenant transaction rows.
- No tenant GPS points or routes outside an approved, time-limited, audited support grant (grant API does not exist yet).
- Synthetic FASTag providers are labelled "Test/synthetic — not a bank" and are never counted as live integrations.
- Live payment gateway shown as **Disabled**; no credential entry fields.

## Missing design assets

No `TransportPro_Super_Admin_UI_V2_2/` folder exists. Missing (not present):

`TransportPro_Super_Admin_UI_V2_2/screens/{light,dark}/` — fastag-provider-catalog, fastag-provider-detail, feature-availability, integration-health, support-access-audit, gps-retention-config

= 6 screens × 2 themes = **12 PNGs missing**. Updated screens reuse V2.1 PNGs as layout base.
