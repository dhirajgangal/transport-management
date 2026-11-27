# TransportPro — Super Admin V2 design reference handoff

Use this kit only after authorized Phase 7/8 frontend gates. Do not change the current backend phase or begin frontend solely because the design kit exists. Keep the earlier kit read-only and preserve all approved design and business rules. Inspect `index.html`, screen-inventory.csv, PNG references in both themes and source CSS/tokens. Map each concept against current `docs/ADMIN_SCREEN_MAP.md`, `docs/UPDATED_UI_SCREEN_MAP.md`, role matrix, OpenAPI and actual backend readiness. Mark missing routes or unapproved features as pending; never invent APIs or data. Design references are not React components.

Implement React + TypeScript using approved existing stack, shared layout, responsive sidebar, topbar, cards, tables, forms, validation, dialogs, permission-aware controls, status text and accessible keyboard/focus interactions. Use Inter/Noto Sans Gujarati/Devanagari via appropriately licensed project fonts. Translate all labels, validation and dates/currency (EN/HI/GU); persist light/dark/system theme and locale. Reuse needed SVG assets and licenses, load indicators, skeletons and reduced-motion behavior. Do not embed full-screen PNGs as working UI. Build and test 1440 desktop, tablet and narrow/mobile widths; verify all locales and themes, empty/loading/error/retry/confirmation flows, and screenshot parity.

Security: platform admin role is distinct from tenant owner/staff/driver. No default private tenant financial/driver records or cross-company operational editing. Use server authorization for every action, minimized aggregate metadata, approved support grants (scope, approval, expiry, audit), no unrestricted impersonation, no credentials or card data in logs/UI, no fake live KPI values. Billing is SaaS only. Plans/limits and feature controls are illustrative, not business approvals. Import/sync/accounting health screens expose safe status metadata only. Future backend features remain disabled until verified. Platform authentication/MFA and safe session handling follow actual API contract.

Review current Git state and docs before implementation; keep work within approved phase, run tests, lint/typecheck/build/E2E and document differences from mockups. Stop at phase gate.


## V2.1 addendum — supersedes conflicting V2 visual references
Read `V2_1_PRODUCT_REQUIREMENTS.md` and `v21-changes.json`. New GPS and subscription designs are future concepts only. Use the premium original PNG artwork selectively and the optimized WebP versions; keep SVG controls.
