# Frontend localization (Phase 8A)

Locales: `en`, `hi`, `gu` in `super-admin/src/i18n/locales`. Visible strings go through `t()`. Hindi and Gujarati are drafts and need native-speaker review. They are not approved translations.

Fonts: Inter, Noto Sans Gujarati, and Noto Sans Devanagari via `@fontsource`, so Gujarati and Hindi do not depend on a CDN at runtime.

Playwright screenshots that show the scripts:

- `super-admin/e2e/screenshots/login-gujarati.png`
- `super-admin/e2e/screenshots/login-hindi.png`
- `super-admin/e2e/screenshots/plans-gujarati.png`
- `super-admin/e2e/screenshots/plans-hindi.png`
- `super-admin/e2e/screenshots/plans-api-gujarati.png`
- `super-admin/e2e/screenshots/plans-api-hindi.png`

Plan effective dates are formatted with `Intl.DateTimeFormat` in Asia/Kolkata. Currency display prefixes the code and keeps the decimal string. There is no floating-point conversion. Feature names in the catalog are the English strings returned by the API.

The V2.2 glossary in `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md` remains the draft reference for later accounting screens. Those screens are not in this phase.
