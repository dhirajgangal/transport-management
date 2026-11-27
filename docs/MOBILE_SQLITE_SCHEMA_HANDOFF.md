# Mobile SQLite schema handoff

Phase 5 delivered the server sync contract. Phase 9 does not create the React Native database. The tables below are the client schema the future app must implement. Server MySQL remains the source of truth.

Encrypt the database with SQLCipher or the platform equivalent before any production build. The Expo Go client probes `PRAGMA cipher_version` and refuses new pending rows when the probe fails (ADR-054). Tokens do not go in this database. See `docs/MOBILE_DATABASE_ENCRYPTION.md`.

## Local tables

| Table | Columns that matter |
|-------|---------------------|
| `sync_meta` | `protocol_version`, `device_uuid`, `company_id`, `user_id`, `last_cursor`, `last_bootstrap_at` |
| `pending_operations` | `operation_uuid`, `operation_type`, `client_entity_uuid`, `payload_json`, `depends_on_operation_uuid`, `attempts`, `last_error_code`, `state` |
| `entity_cache` | `entity_type`, `server_id`, `server_uuid`, `entity_version`, `payload_json`, `company_id` |
| `id_map` | `entity_type`, `client_uuid`, `server_id` |
| `tombstones` | `entity_type`, `server_id`, `server_uuid`, `cursor`, `reason` |
| `pending_attachments` | `client_attachment_uuid`, `local_uri`, `checksum`, `attachable_type`, `client_entity_uuid`, `upload_status`, `attempts` |
| `gps_outbox` | `client_location_uuid`, `payload_json`, `payload_hash`, `session_id`, `state` |

`state` for an operation is `pending`, `blocked_dependency`, `applied`, `conflict`, or `rejected`. Do not drop a `pending` row because the subscription expired.

## Entities the server already syncs

Bootstrap returns role-scoped `vehicles`, `expense_categories`, `fuel_pumps`, and recent `trips`. Driver pump rows omit `current_diesel_rate`. Driver trip rows omit freight.

Push entity types that exist today:

| `operation_type` | Server entity |
|------------------|---------------|
| `trip.create`, `trip.start`, `trip.complete`, `trip.cancel` | `trip` |
| `trip_load.create` | `trip_load` |
| `diesel.create` | `diesel_entry` |
| `trip_expense.create` | `trip_expense` |
| `vehicle_expense.enter` | `vehicle_fixed_expense` (draft, no journal) |
| `odometer.create` | `odometer_log` |
| `trip_advance.create` | `trip_advance` |

Journals, settlements, period close, distribution, and FASTag posting are not offline operations.

## Cache rules

- Partition every row by `user_id` and `company_id`.
- On company switch or logout, quarantine `pending_operations` and `pending_attachments`. Do not delete them.
- Drivers must not cache freight, profit, partner capital, party or pump balances, or vehicles that are not assigned.
- Money in `payload_json` stays a decimal string. Null stays null.
- Client clocks do not authorize a write and do not extend a subscription.

The earlier note in `docs/MOBILE_SQLITE_HANDOFF.md` still applies. This file is the table-level handoff for prompt 02.
