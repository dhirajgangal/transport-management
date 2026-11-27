# Mobile attachment handoff

Attachments are private company files. Phase 9 does not add a public disk or a React Native picker.

## Online upload

`POST /api/v1/attachments` is multipart. The file field is `file`. Allowed types come from `config/transport.uploads` (jpeg, png, webp, pdf by default, size cap `max_kb`).

Optional fields: `purpose`, `category`, `attachable_type`, `attachable_id`.

`attachable_type` accepts only `trip`, `diesel_entry`, `trip_expense`, and `vehicle_expense`. Any other value is `validation_error`.

The caller needs trip, diesel, or expense management permission. Drivers upload only for records they are allowed to see. The stored file is not given a public URL.

## Sync retry

`POST /api/v1/sync/attachments` is the offline retry path. It uses `X-Sync-Device-Id`. Keep the local file until the server acknowledges it. Store `client_attachment_uuid` and a checksum in `pending_attachments`. Retry the same uuid. Do not create a second logical file after a timeout.

Fuel evidence photos on a trip reading are attachment ids. `GET /fuel-tank-movements` returns `opening_photo_attachment_id` and `closing_photo_attachment_id` when a reading exists. A missing photo is null.

## Download

Download through the authenticated attachment route for that company. A token for company A must not receive company B's bytes. Tests for cross-company attachment access stay in the backend suite. A 404 or 403 is the correct result. Do not fall back to a guessed storage path.

## Client rules

- Queue a photo with the parent operation, and upload it after the parent has a server id.
- Show "Saved on device — pending sync" until the upload succeeds.
- On logout, keep the pending file and its metadata with the quarantined queue. Do not orphan the file by deleting only the token.
