# TransportPro — Mobile UI V2 design handoff (reference only)

Keep the original UI kit read-only. Place this directory next to it in the workspace. Do not start frontend work while the backend is running Phase 4C or until the API/mobile approval gate. Review the V2 screen inventory against the current repository screen map and permission matrix, and add any missing routes before frontend implementation.

Use the individual 1170 × 2532 screenshots, scrollable HTML reference layouts and design tokens. Preserve 390 × 844 logical layout intent; implement responsive real React Native components in Expo, not raster screenshots. Do not use the HTML as native production code. All labels must be localized via i18next (EN/HI/GU); these screenshots are Gujarati-first. Use original SVG icons/illustrations only under their included licenses. Do not distribute font files from this kit (none included).

Maintain one application with separate owner, authorized staff and driver routes. Driver: own assigned vehicle/trips, repeated expense entry, one active round trip with ordered loads, no restricted company financial data. Optional freight input and own salary/advance visibility are conditional on explicit API authorization. Rates are configurable, 900 and 1400 client defaults, no 7-day cap. Do not implement unresolved day-counting, B-DRV-03, automatic recognition or other pending financial rules.

Design-only proposal: verify every screen against actual API contracts and approved business decisions; Phase 4C onward screens are not implemented features. No new backend migrations or posting from the UI kit.


## V2.1 addendum — supersedes conflicting V2 visual references
Read `V2_1_PRODUCT_REQUIREMENTS.md` and `v21-changes.json`. New GPS and subscription designs are future concepts only. Use the premium original PNG artwork selectively and the optimized WebP versions; keep SVG controls.
