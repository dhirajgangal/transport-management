# FASTag Statement Import (Phase 6.2B)

Secure private upload of **XLSX/CSV** statements. Stages normalized rows into `fastag_staged_transactions`. **Never auto-posts journals.**

## Flow

1. `POST /accounting/fastag/statement-imports` — upload (sha256 fingerprint, private disk)
2. Inspect headers/sample
3. `POST …/preview` — mapping profile / column map
4. `POST …/validate` — validate + stage (blocked if duplicate content fingerprint)

## Guards

- Max 8MB / 20k rows
- Formula / DDE-like injection rejection
- Read-data-only spreadsheet load (no external workbook execution)
- Original file unchanged on disk
- PDF/SMS/email deferred

## Formats

Generic configurable mappings + synthetic fixtures only until authorized bank formats exist (`B-FASTAG-01/03`).
