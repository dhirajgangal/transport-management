# Database incident record · 28 November 2026

**Status: open. Phase 11 read-only review found no evidence of business-data loss or corruption, but absence of the original state means it cannot be proven.** Do not repair or clean the database without the owner's instruction. Do not copy this database to the VPS. See section 3.

## 1 · C3.1: the API connected to the development database

Facts supplied by the owner on 28 November 2026. The session that wrote this record did not witness the incident and has not checked it against the database.

| | |
|---|---|
| Window | 28 November 2026, 22:33:44 to 22:34:11 IST (17:03:44 to 17:04:11 UTC) |
| Process | `php artisan serve` on port 8410, started for C3.1 live checks |
| Wrong target | `transportpro` on port 3306 |
| Cause | The intended `DB_*` environment variables did not reach the PHP worker |
| Requests | 3 health checks, 2 CSRF cookie requests, 2 support sign-ins, both failed |
| Possible writes | Anonymous sessions and rate-limiter cache entries |
| Verified effect | None. Business-data integrity remains unverified |

**What these requests can write, from source only** (`1e92410`; not checked against the database):

- The health check reads the server version. `AppServiceProvider` sets a session variable. Neither writes rows.
- A CSRF cookie or sign-in request can start a database session and add rows to `sessions`.
- Sign-in passes two rate limits that write to the database cache store.
- A failed platform sign-in stops before `last_login_at`, the audit log and authentication, so that path writes no user or audit row.
- The framework can also delete rows: session garbage collection removes expired sessions on a small share of requests (`config/session.php`, lottery 2 in 100), and the database cache removes expired entries it reads.

**Consistent with, but not proof:** `backend/storage/logs/laravel.log` has no error entry between 17:03 and 17:04 UTC. No process was listening on port 8410 when this record was completed. The cause matches the `artisan serve` hazard below.

**Open:** which rows, if any, were added or removed, and how to verify integrity. Both need the owner's decision before anyone reads that database.

## 2 · Development database migrated (recorded earlier)

Source: [CODEX_HANDOFF.md](../CODEX_HANDOFF.md), written by the account-transfer session. That session confirmed to the C3.1 verification session that it witnessed this through the owner's output. It was not re-checked here.

- The instruction and approved plan kept migration `2026_11_28_120000_a2_transfer_client_uuid` off `transportpro`. The completion report then directed the owner to run `php artisan migrate`, and the owner ran it at 16:30:32 IST (11:00:32 UTC).
- Recorded changes: nullable `payment_account_transfers.client_uuid`, unique key `(company_id, client_uuid)`, and one `migrations` row (id 31, batch 2).
- That session reported no business data modified or deleted, from read-only counts and the binary log at the time of its review. The statement has not been verified since.
- Owner decision recorded there: keep the column.

## Observations from the verification session

These come from project files and the local process list.

- `backend/storage/logs/laravel.log` shows two artisan start-ups at 16:51:36 and 16:51:40 UTC aimed at `127.0.0.1:33417`, database `transportpro`. Both failed with `1049 Unknown database`.
- No error entry dated 28 November in that log names port 3306. Successful statements are not logged, so this does not show that nothing reached 3306.
- A developer API (`php artisan serve` on port 8000, started 20:10:45 IST) was running throughout verification. It reads `backend/.env`, which names `transportpro` on port 3306. The verification session did not start, call or stop it.

## Hazards that reach port 3306 by default

- `AppServiceProvider::boot` runs a statement on the configured database, so any artisan command without overrides connects to the database in `backend/.env`.
- `php artisan serve` does not pass `DB_*` environment overrides to the PHP server it starts. An override on the command line is silently replaced by `backend/.env`.
- `backend/phpunit.xml` defaults to port 3306, database `transportpro_testing`, and tests that refresh the database would erase its retained records.
- `backend/.env.a1` also names port 3306 `transportpro_testing`.

For isolated work use [scripts/c3-1-isolation](../../scripts/c3-1-isolation/README.md).

## 3 · Phase 11 read-only review (6 December 2026)

Authorised by the owner in the Phase 11 request. Only `SELECT`/`SHOW`/information_schema statements ran, against `transportpro`. Nothing was written, repaired or deleted.

| Check | Result |
|---|---|
| Migrations | 41 applied, 41 migration files, none pending. Highest migrations id 44 (gaps from earlier squashing are not a loss indicator). |
| Storage engine | All 144 tables InnoDB. |
| Foreign keys | 585 foreign keys checked with anti-joins: 0 orphaned rows. |
| Sessions | 9 rows, oldest 29 Nov 2026. None dated in the incident window (17:00-17:10 UTC, 28 Nov). Session rows from the window may have been garbage-collected, which is the expected effect of the lottery described in section 1. |
| Business row counts | Plausible and internally consistent: 10 companies, 22 users, 20 trips, 4 diesel entries, 3 trip expenses, 2 payment accounts; no ledger rows posted (`journal_entries` = 0). No table is empty that the history says should have data. |
| Binary log | `log_bin` is ON, so a point-in-time review is possible. The `mysql`/`mysqlbinlog` CLIs are not installed on this Mac, so the binary log was **not** read. |

**Audit events inside the window.** `audit_events` has seven rows between 17:00 and 17:11 UTC on 28 Nov: platform login (17:00:45), three `saas.plan.updated` (17:03:54, 17:04:06, 17:04:21), `platform.company.created` (17:06:02), `platform.company.activated` (17:06:18) and another platform login (17:10:25). These are authenticated platform actions, so they cannot have come from the two *failed* sign-ins recorded in section 1. They are consistent with ordinary owner work on the port 8000 API, which ran throughout. They are not proof that the port 8410 process wrote nothing else.

**Conclusion.**

- No orphaned rows, no missing migrations, no non-InnoDB tables, no business table in an implausible state.
- The incident can only be closed by comparing against a backup taken before 28 Nov 22:33 IST or by reading the binary log for 17:03:44-17:04:11 UTC. Neither was available here.
- Remaining uncertainty: which `sessions` and `cache` rows (if any) were added or removed in that 27-second window. Those tables hold no business data.
- **Decision for the owner:** either accept the low residual risk and mark the incident closed, or provide a pre-incident backup or install the MySQL client so the binary log can be read.
- **UAT rule:** the local `transportpro` database is not copied to the VPS. The VPS starts from a clean migrated database (see `docs/UAT_DEPLOYMENT_PLAN.md`).
