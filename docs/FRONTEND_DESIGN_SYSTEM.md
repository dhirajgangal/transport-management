# Frontend design system (Phase 7)

Tokens from `TransportPro_Super_Admin_UI_V2_1/design-tokens.json`:

| Token | Value |
|-------|-------|
| Primary | `#1264E8` |
| Accent | `#38BDF8` |
| Success | `#059669` |
| Error | `#DC2626` |
| Light canvas | `#F1F7FD` |
| Light surface | `#FFFFFF` |
| Dark canvas | `#101E34` |
| Dark surface | `#172C46` |
| Sidebar | 242px |
| Card radius | 15px |

Theme is light, dark, or system, stored in `transportpro-super-admin-ui`. `.dark` is set on `<html>`. Focus uses a 2px primary outline. `prefers-reduced-motion` shortens animation.

Navigation uses Lucide SVG icons. Module cards and the login illustration use copied V2.1 assets (`src/assets/icons/*.webp`, `src/assets/illustrations/highway-truck.png`). The Font Awesome license file is copied beside them. Design-kit folders were not modified. V2.2 PNGs are still absent, so screens follow the V2.1 references plus the V2.2 written specs.

Unknown amounts render the localized word for unknown. They do not render `0`.

## Design freeze (2026-11-26)

`docs/UI_DESIGN_FREEZE.md` freezes the current Super Admin system for later work: branding, navy sidebar, header, this palette, typography, spacing, cards, tables, forms, dialogs, the tabbed plan editor, the subscription summary preview, responsive layout, light/dark/system, English/Hindi/Gujarati, and the existing icons and highway-truck illustration.

Do not redesign those pieces for a new feature. Reuse `super-admin/src/components`. Avoid a global stylesheet change unless the screen cannot be built from the existing components. Visual baseline approval is separate and is still open. See `docs/ui-baseline-manifest.json`.
