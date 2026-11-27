# V2.1 update

76 unique screen concepts; 152 Light/Dark PNG files at 2880 × 1800. Existing V2 screen concepts retained; new and selected changed screens re-rendered. Open `index.html`. See `V2_1_PRODUCT_REQUIREMENTS.md`.

# TransportPro Super Admin UI Kit V2

## Open
Extract the ZIP, then open `index.html` in a modern browser. Filter by module, search by title (English or Gujarati), and select light or dark. Open the HTML layout or the 2880 × 1800 PNG for each concept. Design viewport 1440 × 900 CSS px, 2× raster export. `screens.js`, `render.js`, `styles.css` are editable reference source, not React application code.

## Scope
67 distinct screen concepts, each with light and dark references. Covers platform authentication/MFA/reset, dashboard, tenant lifecycle, plan/feature limits, SaaS billing, platform roles/audit, aggregate fleet/trip/member analytics, system/queue/sync/import/accounting integrity metadata, support grants/tickets, settings, and UI states. Based on the earlier Super Admin design kit, mobile V2 tokens, and master prompt's Phase 6–8 requirements, extended with the accounting/offline planning discussed in the chat. Screen inventory is a proposed visual map; verify against latest repository docs and API before implementing. No API routes are asserted ready.

## Design and security
Blue sidebar and restrained blue/cyan accents; primary #1264E8, light background #F1F7FD, dark background #101E34, dark card #172C46. All records, amounts, role matrices, plan names/prices and statuses are illustrative synthetic examples. Subscription invoices are SaaS invoices, not freight invoices. No default private tenant financial or driver records. Support access requires authorized scope, approval, expiration and audit. No live API calls, real payment actions, password handling or tenant editing. Financial/other future modules are design concepts, not approval to implement or activate them.

English-first with Gujarati screen subtitles; full Hindi/Gujarati UI translation is a future implementation requirement. Fonts use system Inter/Noto fallbacks; font files are not included. Original licensed SVG icons, illustrations and GIF/SVG/Lottie loaders are copied from existing admin assets; licenses included. Source UI controls are visual examples, not working business operations. The gallery filters, screen navigation and theme preview links work locally. PNGs are static, no claim that they animate. Real UI must use accessible translated components, reduced-motion and actual API states. Desktop 1440×900 visual exports; HTML includes responsive CSS, but mobile/tablet production responsiveness and device/accessibility testing are not certified.

## Contents
- `index.html`: local screen gallery
- `screens/{light,dark}`: 2× PNGs
- `thumbnails`: local gallery previews
- `design-boards`: contact sheets
- `screen-inventory.csv`: role/module handoff map
- `screen.html`, `screens.js`, `render.js`, `styles.css`: reference source
- `design-tokens.json`: shared visual tokens
- `assets`: icons, illustrations, loading assets, original license
- `CURSOR_UI_HANDOFF.md`: implementation guidance
- `render-verification.json`: browser viewport verification results


V2.1 is a design kit, not live GPS, billing or code. Prices, trial terms, sample GPS metrics and plan assignments are illustrative. Original crops preserved; new badge icons are adaptations. Old boards are retained as V2 references; new V2.1 boards are numbered 05+ (mobile) / 06+ (admin).
