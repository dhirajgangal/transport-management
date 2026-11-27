# Excel export contract (Phase 4F)

- Library: `phpoffice/phpspreadsheet` ^5
- Formats: real XLSX (not CSV renamed)
- Monetary cells: numeric with `#,##0.00`
- Formula injection: leading `=+-@` prefixed with `'`
- Round-trip layout: one freight row per load; shared expenses once
- Storage: private disk (`storage/app/private`)
- Locales: `en` / `hi` / `gu` labels
