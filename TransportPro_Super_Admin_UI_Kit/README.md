# TransportPro Super Admin UI Kit

Based on the two approved Gujarati desktop concept boards. Screen PNGs are individual crops, not editable screens. Only the two dark dashboard variants actually shown are extracted; remaining dark pages need implementation using the design tokens. Some generated Gujarati text and values need correction.

Icons and illustrations reuse the mobile kit to keep branding consistent; PNGs from the original asset sheet may include background/glow. SVGs from the mobile kit are Font Awesome alternatives (see included license), not exact vectorizations. Ten additional original outline icons are included as SVG and PNG.

Loading: GIF, animated SVG and Lottie JSON for page, data/API, and login, light/dark (shared ring motion from mobile kit). Truck loading screenshots are static design references. Web CSS includes spinner and skeleton animations, with reduced-motion support. Use GIF or SVG via img, or CSS with accessible localized status labels.

Production: enforce platform admin permissions and tenant isolation; do not expose or modify tenant financial records by default. Use audited support access. Dashboard figures are mock data. Translate all labels into English, Hindi and Gujarati using i18n. Fonts: Inter, Noto Sans Gujarati and Noto Sans Devanagari (not bundled).
