# MySQL concurrency tests (Phase 4F)

Suite: `tests/Feature/Accounting/MySqlConcurrencyTest.php`  
Database: `transportpro_testing` (InnoDB required)

## Covered

| Scenario | Evidence |
|----------|----------|
| Duplicate financial source posting | Second `JournalPoster::post` returns same journal; one `financial_source_postings` row |
| Closing prepare idempotency | Concurrent prepare returns same `monthly_closings.id` |
| Posting after period lock | `period_locked` AccountingException |
| Allocation source idempotency | Repeat allocate purpose posts once |
| Engine check | `financial_source_postings` ENGINE = InnoDB |

## Limitation

True multi-process parallel workers were not spawned in this gate. Tests prove lock/idempotency semantics under transactional `lockForUpdate` on isolated MySQL. Dedicated OS-level stress remains optional follow-up — do not claim multi-process stress PASS beyond this suite.
