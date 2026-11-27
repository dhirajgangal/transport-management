# Design system V2.1 (primary visual reference)

**Status:** Documentation sync only — no frontend implementation in this phase.

## Primary kits (read-only)

| Kit | Inventory (verified) | Path |
|-----|----------------------|------|
| Mobile UI V2.1 | **147** unique screens / **294** PNG (light+dark) | `TransportPro_Mobile_UI_V2_1/` |
| Super Admin UI V2.1 | **76** unique screens / **152** PNG (light+dark) | `TransportPro_Super_Admin_UI_V2_1/` |

Older kits (`TransportPro_UI_Kit/`, `TransportPro_Mobile_UI_V2/`, `TransportPro_Super_Admin_UI_Kit/`) remain **historical** references. Prefer V2.1 for future Phase 7–8 / mobile UI work.

Do **not** modify kit source files. Copy only required runtime assets into apps and retain licenses.

## Tokens (unchanged)

| Token | Value |
|-------|-------|
| Primary | `#1264E8` |
| Accent cyan | `#38BDF8` |
| Success | `#059669` |
| Light background | `#F1F7FD` |
| Light cards | `#FFFFFF` |
| Dark background | `#101E34` |
| Dark cards | `#172C46` |
| Error | `#DC2626` |

## Permanent product UI rules

- English, Hindi, Gujarati localization.
- Light, Dark, and System themes.
- Premium 3D PNG/WebP module icons; lightweight SVG for navigation/forms.
- Accessible touch targets; Lottie + reduced-motion support.
- Offline, loading, empty, error, and success states.
- Real interactive components only — never full-screen screenshots as working UI.
- Design amounts, plans, GPS metrics, and sample vehicle labels are **illustrative**.

## Related future docs

- Subscription (Phase 6): `docs/SUBSCRIPTION_REQUIREMENTS.md`
- GPS (Phase 6.1 proposal): `docs/GPS_TRACKING_REQUIREMENTS.md`

Handoff files inside kits: `README.md`, `CURSOR_UI_HANDOFF.md`, `V2_1_PRODUCT_REQUIREMENTS.md`, `screen-inventory.csv`, `design-tokens.json`.
