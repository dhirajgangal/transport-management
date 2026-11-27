# Mobile SQLite Handoff (after Phase 5 API)

Phase 5 delivers **backend sync contracts only**. React Native / Expo SQLite storage is **not** implemented here.

## Required local model (prompt 02)

| Store | Contents |
|-------|----------|
| `sync_meta` | protocol version, device_uuid, last_cursor, last_bootstrap_at |
| `pending_operations` | operation_uuid, type, payload, depends_on, attempts, last_error |
| `entity_cache` | role-scoped entities + server entity_version |
| `tombstones` | visibility_revoke / delete cursors applied locally |
| `pending_attachments` | client_attachment_uuid, local_uri, checksum, upload_status |

## Hard rules

1. Encrypt SQLite (SQLCipher or platform equivalent) before production  
2. Store Sanctum tokens in secure storage only  
3. Never trust offline timestamps for authorization or entitlements  
4. Company switch / logout: quarantine pending ops; never silent discard  
5. Drivers must never cache freight, profit, partner capital, or unrelated vehicles  
6. Offline money math is provisional; server BCMath / domain services are authoritative  
7. Rebootstrap on `sync_cursor_expired` while retaining `pending_operations`  
8. Push allowlisted ops only; never invent journal/settlement/close payloads client-side  

## Suggested sync loop

1. Ensure device registered  
2. If no cursor → bootstrap  
3. Pull pages until `has_more=false`  
4. Push pending ops (dependency-ordered)  
5. Upload pending attachments  
6. Persist next_cursor + operation results  

## UI kit

Preserve V2.1 offline pending / sync status screens as design references only until APIs are integrated under prompt 02.
