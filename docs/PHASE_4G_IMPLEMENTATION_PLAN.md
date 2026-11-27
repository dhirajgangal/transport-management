# Phase 4G / 4G.1 implementation plan

Status: **4G staging + 4G.1 carry-over implemented** — awaiting approval gate.

## Delivered (4G)

1. Inclusive trip day counter + compensation quote/entry date-range support (ADR-040).
2. Salaried allowance additive to monthly salary documented and flagged on quotes.
3. Excel import staging pipeline: upload → parse → validate → map → preview → approve.
4. `attempt-apply` blocked with `import_financial_posting_blocked`.
5. Synthetic tests; customer workbooks never imported into production automatically.

## Delivered (4G.1)

1. Cash Credit facilities (drawdown / principal repay / actual interest once).
2. Online toll payments + FASTag wallet path preserved.
3. Daily expense enter vs financial post permissions.
4. Operational-only import commit; duplicate SHA warning; five-workbook profile verification (read-only).
5. Noto Gujarati/Devanagari PDF fonts (OFL); OTL fallback when mPDF GPOS unsupported.

## Not delivered (by design)

- Automatic financial journal creation from Excel / historical opening balance posting
- Production customer workbook apply
- Invented CC rates, shared-vehicle CC allocation, exact toll banking mechanism
- Phase 5 offline sync / billing / GPS / frontend
