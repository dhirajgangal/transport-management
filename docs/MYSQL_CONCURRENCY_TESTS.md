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

## Multi-process transfers

`tests/Feature/Accounting/PaymentAccountTransferConcurrencyTest.php` starts 8 separate PHP processes per round, releases them together, and checks that their requests overlapped. It covers identical requests (with and without `Idempotency-Key`) and distinct transfers with identical terms. A further case holds a row lock from a second connection and checks that a lock wait timeout is attempted once. It migrates `transportpro_testing` fresh for each case.

`tests/Feature/Accounting/PaymentAccountTransferCancelRaceTest.php` runs a transfer and its cancellation in separate processes, pauses one inside its transaction, and checks that exactly one wins. Three pause points run at REPEATABLE READ and READ COMMITTED.

## Limitation

True multi-process parallel workers were not spawned in the Phase 4F gate. Tests prove lock/idempotency semantics under transactional `lockForUpdate` on isolated MySQL. Dedicated OS-level stress remains optional follow-up — do not claim multi-process stress PASS beyond this suite.
