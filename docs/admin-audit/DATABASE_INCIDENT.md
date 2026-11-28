# Database incident record · 28 November 2026

**Status: open. Business-data integrity remains unverified.** The development database has not been accessed to investigate, repair or clean it. Do not access or clean it without the owner's instruction.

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
