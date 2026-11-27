# Offline Attachment Protocol (Phase 5)

## Flow

1. Client generates `client_attachment_uuid` before capture  
2. Compute SHA-256 of file bytes  
3. Retain local file until server returns `status: stored`  
4. `POST /api/v1/sync/attachments` (multipart) with:
   - `file`
   - `client_attachment_uuid`
   - optional `checksum_sha256`
   - optional `operation_uuid`, `parent_entity_type`, `parent_client_entity_uuid`, `parent_server_entity_id`, `purpose`
5. On network loss, retry with the **same** `client_attachment_uuid`  
6. Server returns prior `attachment_id` (`replayed: true`) — no duplicate expense records

## Server rules

- Private `local` disk under `companies/{id}/sync-receipts/`
- MIME/size validation via `transport.uploads.*`
- Tenant-scoped unique `(company_id, client_attachment_uuid)`
- Checksum mismatch → `sync_attachment_checksum_mismatch`
- Orphan cleanup policy (future job): attachments with `status=pending` older than N days and no parent link may be purged; clients must re-upload if still needed

## Client retention

Do not delete local photos until:

1. Upload response `status=stored`, **and**  
2. Any parent expense/diesel operation that references the attachment is `applied` (or explicitly unlinked by user)
