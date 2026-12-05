/** Local schema version. The database is opened only with SQLCipher. Do not store bearer tokens here. */
export const SCHEMA_VERSION = 3;
export const SYNC_PROTOCOL_VERSION = '1.0';

export const MIGRATION_V1 = `
CREATE TABLE IF NOT EXISTS sync_meta (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  protocol_version TEXT NOT NULL,
  device_uuid TEXT,
  last_cursor TEXT,
  last_bootstrap_at TEXT,
  UNIQUE (user_id, company_id)
);
CREATE TABLE IF NOT EXISTS pending_operations (
  operation_uuid TEXT PRIMARY KEY NOT NULL,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  operation_type TEXT NOT NULL,
  client_entity_uuid TEXT,
  payload_json TEXT NOT NULL,
  depends_on_operation_uuid TEXT,
  attempts INTEGER NOT NULL DEFAULT 0,
  last_error_code TEXT,
  state TEXT NOT NULL,
  quarantined INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS entity_cache (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  entity_type TEXT NOT NULL,
  server_id INTEGER,
  server_uuid TEXT,
  entity_version INTEGER,
  payload_json TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS id_map (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  entity_type TEXT NOT NULL,
  client_uuid TEXT NOT NULL,
  server_id INTEGER
);
CREATE TABLE IF NOT EXISTS tombstones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  entity_type TEXT NOT NULL,
  server_id INTEGER,
  server_uuid TEXT,
  cursor TEXT,
  reason TEXT
);
CREATE TABLE IF NOT EXISTS pending_attachments (
  client_attachment_uuid TEXT PRIMARY KEY NOT NULL,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  local_uri TEXT NOT NULL,
  checksum TEXT,
  attachable_type TEXT,
  client_entity_uuid TEXT,
  upload_status TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  quarantined INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS gps_outbox (
  client_location_uuid TEXT PRIMARY KEY NOT NULL,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  payload_json TEXT NOT NULL,
  payload_hash TEXT,
  session_id TEXT,
  state TEXT NOT NULL
);
`;

/** Version 2: receipt bytes live inside the encrypted database, never as loose files. */
export const MIGRATION_V2 = `
ALTER TABLE pending_operations ADD COLUMN error_message TEXT;
ALTER TABLE pending_attachments ADD COLUMN bytes BLOB;
ALTER TABLE pending_attachments ADD COLUMN mime_type TEXT;
ALTER TABLE pending_attachments ADD COLUMN file_name TEXT;
ALTER TABLE pending_attachments ADD COLUMN operation_uuid TEXT;
ALTER TABLE pending_attachments ADD COLUMN purpose TEXT;
ALTER TABLE sync_meta ADD COLUMN device_id INTEGER;
ALTER TABLE sync_meta ADD COLUMN bootstrap_json TEXT;
CREATE TABLE IF NOT EXISTS session_cache (
  id INTEGER PRIMARY KEY NOT NULL,
  json TEXT NOT NULL
);
`;

/** Version 3: the one tracking session this phone is running, so a background task can find it. */
export const MIGRATION_V3 = `
CREATE TABLE IF NOT EXISTS gps_state (
  id INTEGER PRIMARY KEY NOT NULL,
  user_id INTEGER NOT NULL,
  company_id INTEGER NOT NULL,
  device_id INTEGER NOT NULL,
  session_id INTEGER NOT NULL,
  trip_id INTEGER NOT NULL,
  vehicle_id INTEGER NOT NULL,
  stopping INTEGER NOT NULL DEFAULT 0
);
`;

export function scopedPendingSql(userId: number, companyId: number): { sql: string; params: number[] } {
  return {
    sql: `SELECT operation_uuid, operation_type, state, payload_json
          FROM pending_operations
          WHERE user_id = ? AND company_id = ? AND quarantined = 0`,
    params: [userId, companyId],
  };
}

export function activateCompanyNamespaceSql(userId: number, companyId: number): { sql: string; params: number[] }[] {
  return [
    {
      sql: `UPDATE pending_operations SET quarantined = 1 WHERE user_id = ? AND company_id != ?`,
      params: [userId, companyId],
    },
    {
      sql: `UPDATE pending_operations SET quarantined = 0 WHERE user_id = ? AND company_id = ?`,
      params: [userId, companyId],
    },
    {
      sql: `UPDATE pending_attachments SET quarantined = 1 WHERE user_id = ? AND company_id != ?`,
      params: [userId, companyId],
    },
    {
      sql: `UPDATE pending_attachments SET quarantined = 0 WHERE user_id = ? AND company_id = ?`,
      params: [userId, companyId],
    },
  ];
}
