# Journal posting engine (Phase 4A)

## Transaction boundary

`JournalPoster::post()` runs in a single DB transaction:

1. Lock `financial_source_postings` unique key `(company_id, source_type, source_id, purpose)`; a `cancelled` row refuses the posting (ADR-057)
2. Replay if identical payload hash; **409** if conflicting payload
3. Assert accounting period writable for business date
4. Normalize lines (XOR debit/credit, company-scoped accounts + dimensions)
5. Assert Σ debit = Σ credit exactly (BCMath)
6. Insert `journal_entries` + `journal_entry_lines`
7. Insert source posting row
8. Audit `journal.posted`

Failed posts leave **zero** partial journals.

## Immutability & reversal

Posted entries are never edited in place. `JournalReversalService` creates an opposite balanced entry linked by `reverses_journal_entry_id`, marks original `reversed`, requires reason, respects period locks.

## Freight source exclusivity (ADR-034 / Case G)

`assertFreightSourceExclusivity()` rejects simultaneous `trip_freight:*` and `trip_load_freight:*` revenue sources. Automatic freight recognition is **not** enabled in 4A.

## Not exposed

Unrestricted public journal create API is intentionally omitted. Engine is used by services/tests; operational auto-posting waits for approved recognition rules (4B+).
