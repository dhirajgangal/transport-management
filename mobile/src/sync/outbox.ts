import { withTransaction, type SqlExecutor } from '@/database/migrate';
import { isAllowlisted, type PushResult, type QueueState } from '@/sync/protocol';

/** The signed-in user and company a row belongs to. Every query is limited to both. */
export type Scope = { userId: number; companyId: number };

/** Entries the app offers offline. Money postings are never queued. */
export const OFFLINE_ENTRY_TYPES = ['trip.create', 'trip_load.create', 'trip.start', 'trip.complete', 'diesel.create', 'trip_expense.create', 'odometer.create'] as const;
export type OfflineEntryType = (typeof OFFLINE_ENTRY_TYPES)[number];

export type QueueRow = {
  operation_uuid: string;
  operation_type: string;
  client_entity_uuid: string | null;
  depends_on_operation_uuid: string | null;
  payload_json: string;
  state: QueueState;
  attempts: number;
  last_error_code: string | null;
  error_message: string | null;
  created_at: string;
  attachments: number;
};

export type OfflineReceipt = { uuid: string; bytes: Uint8Array; checksum: string; name: string; mimeType: string; purpose: string };

export type StoredReceipt = {
  client_attachment_uuid: string;
  bytes: Uint8Array | null;
  checksum: string;
  file_name: string;
  mime_type: string;
  purpose: string;
  operation_uuid: string;
};

let chain: Promise<unknown> = Promise.resolve();

/** One writer at a time: the app shares a single connection, so transactions must not interleave. */
export function exclusive<T>(work: () => Promise<T>): Promise<T> {
  const run = chain.then(work, work);
  chain = run.catch(() => undefined);
  return run;
}

export function queueEntry(
  db: SqlExecutor,
  scope: Scope,
  entry: {
    operationUuid: string;
    type: OfflineEntryType;
    clientEntityUuid: string;
    payload: Record<string, unknown>;
    dependsOn?: string | null;
    receipt?: OfflineReceipt | null;
    createdAt: string;
  },
): Promise<void> {
  if (!isAllowlisted(entry.type) || !(OFFLINE_ENTRY_TYPES as readonly string[]).includes(entry.type)) {
    return Promise.reject(new Error('not an offline entry'));
  }
  const receipt = entry.receipt ?? null;
  // The payload is written once and sent byte for byte on every retry; the server compares its hash.
  const payload = JSON.stringify(receipt ? { ...entry.payload, receipt_client_attachment_uuid: receipt.uuid } : entry.payload);
  return exclusive(() => withTransaction(db, async () => {
    await db.run(
      `INSERT INTO pending_operations (operation_uuid, user_id, company_id, operation_type, client_entity_uuid,
        payload_json, depends_on_operation_uuid, attempts, state, quarantined, created_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'pending', 0, ?)`,
      [entry.operationUuid, scope.userId, scope.companyId, entry.type, entry.clientEntityUuid, payload, entry.dependsOn ?? null, entry.createdAt],
    );
    if (receipt) {
      await db.run(
        `INSERT INTO pending_attachments (client_attachment_uuid, user_id, company_id, local_uri, checksum, upload_status,
          attempts, quarantined, bytes, mime_type, file_name, operation_uuid, purpose)
         VALUES (?, ?, ?, '', ?, 'pending', 0, 0, ?, ?, ?, ?, ?)`,
        [receipt.uuid, scope.userId, scope.companyId, receipt.checksum, receipt.bytes, receipt.mimeType, receipt.name, entry.operationUuid, receipt.purpose],
      );
    }
  }));
}

export function listQueue(db: SqlExecutor, scope: Scope): Promise<QueueRow[]> {
  return db.all<QueueRow>(
    `SELECT o.operation_uuid, o.operation_type, o.client_entity_uuid, o.depends_on_operation_uuid, o.payload_json, o.state,
       o.attempts, o.last_error_code, o.error_message, o.created_at,
       (SELECT count(*) FROM pending_attachments a WHERE a.operation_uuid = o.operation_uuid) AS attachments
     FROM pending_operations o
     WHERE o.user_id = ? AND o.company_id = ? AND o.quarantined = 0
     ORDER BY o.created_at, o.rowid`,
    [scope.userId, scope.companyId],
  );
}

export function receiptsToUpload(db: SqlExecutor, scope: Scope): Promise<StoredReceipt[]> {
  return db.all<StoredReceipt>(
    `SELECT a.client_attachment_uuid, a.bytes, a.checksum, a.file_name, a.mime_type, a.purpose, a.operation_uuid
     FROM pending_attachments a JOIN pending_operations o ON o.operation_uuid = a.operation_uuid
     WHERE a.user_id = ? AND a.company_id = ? AND a.quarantined = 0 AND a.upload_status != 'stored' AND o.state = 'pending'`,
    [scope.userId, scope.companyId],
  );
}

export function discardedReceipts(db: SqlExecutor, scope: Scope): Promise<{ client_attachment_uuid: string }[]> {
  return db.all(`SELECT client_attachment_uuid FROM pending_attachments WHERE user_id = ? AND company_id = ? AND quarantined = 0 AND upload_status = 'discarded'`, [scope.userId, scope.companyId]);
}

export function forgetReceipt(db: SqlExecutor, scope: Scope, uuid: string): Promise<void> {
  return exclusive(() => db.run('DELETE FROM pending_attachments WHERE client_attachment_uuid = ? AND user_id = ? AND company_id = ?', [uuid, scope.userId, scope.companyId]));
}

/** The bytes are dropped once the server has stored them. */
export function markReceiptStored(db: SqlExecutor, scope: Scope, uuid: string): Promise<void> {
  return exclusive(() => db.run(
    `UPDATE pending_attachments SET upload_status = 'stored', bytes = NULL
     WHERE client_attachment_uuid = ? AND user_id = ? AND company_id = ?`,
    [uuid, scope.userId, scope.companyId],
  ));
}

export function markEntry(db: SqlExecutor, scope: Scope, uuid: string, state: QueueState, code: string | null, message: string | null): Promise<void> {
  return exclusive(() => db.run(
    `UPDATE pending_operations SET state = ?, last_error_code = ?, error_message = ?, attempts = attempts + 1
     WHERE operation_uuid = ? AND user_id = ? AND company_id = ?`,
    [state, code, message, uuid, scope.userId, scope.companyId],
  ));
}

/** Applies one server answer. A server failure stays pending and is sent again under the same id. */
export function recordResult(db: SqlExecutor, scope: Scope, result: PushResult & { message?: string | null }): Promise<void> {
  const state: QueueState =
    result.status === 'applied' || result.status === 'conflict' || result.status === 'rejected' || result.status === 'blocked_dependency'
      ? result.status
      : 'pending';
  return markEntry(db, scope, result.operation_uuid, state, result.error_code ?? null, result.message ?? null);
}

/** Removes an unsent or refused entry and its receipt. An applied entry is kept as history. */
export function discardEntry(db: SqlExecutor, scope: Scope, uuid: string): Promise<void> {
  return exclusive(() => withTransaction(db, async () => {
    const params = [uuid, scope.userId, scope.companyId];
    const unapplied = await db.all<{ state: string }>(`SELECT state FROM pending_operations WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND state != 'applied'`, params);
    if (unapplied.length === 0) return;
    // A receipt the server already holds is remembered until the server has removed it too.
    await db.run(`UPDATE pending_attachments SET upload_status = 'discarded', bytes = NULL
      WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND upload_status = 'stored'`, params);
    await db.run(`DELETE FROM pending_attachments WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND upload_status != 'discarded'`, params);
    await db.run(`DELETE FROM pending_operations WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND state != 'applied'`, params);
  }));
}

/**
 * Sends a refused entry again under a new operation id (the server keeps its answer for the old one).
 * The entry id is unchanged, so the server can still recognise the same record.
 */
export function retryEntry(db: SqlExecutor, scope: Scope, uuid: string, nextUuid: string): Promise<void> {
  return exclusive(() => withTransaction(db, async () => {
    const tail = [uuid, scope.userId, scope.companyId];
    await db.run(
      `UPDATE pending_operations SET operation_uuid = ?, state = 'pending', last_error_code = NULL, error_message = NULL
       WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND state IN ('rejected', 'conflict')`,
      [nextUuid, ...tail],
    );
    await db.run('UPDATE pending_attachments SET operation_uuid = ? WHERE operation_uuid = ? AND user_id = ? AND company_id = ?', [nextUuid, ...tail]);
    await db.run('UPDATE pending_operations SET depends_on_operation_uuid = ? WHERE depends_on_operation_uuid = ? AND user_id = ? AND company_id = ?', [nextUuid, ...tail]);
  }));
}

/** Marks an entry the user corrected after a refusal, until the server accepts it. */
export const CORRECTED_CODE = 'corrected_on_phone';

/**
 * Sends a definitively refused entry again with the user's corrections. Only a `rejected` entry qualifies:
 * nothing was saved for it, so a new operation id with the same entry id cannot make a second record.
 * Its receipt stays attached. Anything else (pending, conflicting, unclear) is left untouched.
 */
export function correctEntry(db: SqlExecutor, scope: Scope, uuid: string, nextUuid: string, payload: Record<string, unknown>): Promise<boolean> {
  return exclusive(() => withTransaction(db, async () => {
    const tail = [uuid, scope.userId, scope.companyId];
    const rows = await db.all<{ state: string; last_error_code: string | null }>(
      'SELECT state, last_error_code FROM pending_operations WHERE operation_uuid = ? AND user_id = ? AND company_id = ?', tail);
    if (rows.length !== 1 || rows[0].state !== 'rejected' || rows[0].last_error_code === 'sync_idempotency_payload_conflict') return false;
    await db.run(
      `UPDATE pending_operations SET operation_uuid = ?, payload_json = ?, state = 'pending', last_error_code = ?, error_message = NULL
       WHERE operation_uuid = ? AND user_id = ? AND company_id = ? AND state = 'rejected'`,
      [nextUuid, JSON.stringify(payload), CORRECTED_CODE, ...tail],
    );
    await db.run('UPDATE pending_attachments SET operation_uuid = ? WHERE operation_uuid = ? AND user_id = ? AND company_id = ?', [nextUuid, ...tail]);
    await db.run('UPDATE pending_operations SET depends_on_operation_uuid = ? WHERE depends_on_operation_uuid = ? AND user_id = ? AND company_id = ?', [nextUuid, ...tail]);
    return true;
  }));
}

export function pruneApplied(db: SqlExecutor, scope: Scope, keep = 20): Promise<void> {
  return exclusive(async () => {
    const params = [scope.userId, scope.companyId];
    await db.run(
      `DELETE FROM pending_operations WHERE user_id = ? AND company_id = ? AND state = 'applied' AND operation_uuid NOT IN (
         SELECT operation_uuid FROM pending_operations WHERE user_id = ? AND company_id = ? AND state = 'applied'
         ORDER BY created_at DESC LIMIT ${Math.max(0, Math.trunc(keep))})`,
      [...params, ...params],
    );
    await db.run(
      `DELETE FROM pending_attachments WHERE user_id = ? AND company_id = ? AND upload_status = 'stored'
       AND operation_uuid NOT IN (SELECT operation_uuid FROM pending_operations)`,
      params,
    );
  });
}

export type Meta = { device_id: number | null; bootstrap_json: string | null; last_bootstrap_at: string | null };

export async function readMeta(db: SqlExecutor, scope: Scope): Promise<Meta | null> {
  const rows = await db.all<Meta>('SELECT device_id, bootstrap_json, last_bootstrap_at FROM sync_meta WHERE user_id = ? AND company_id = ?', [scope.userId, scope.companyId]);
  return rows[0] ?? null;
}

export function writeMeta(db: SqlExecutor, scope: Scope, change: Partial<Meta>): Promise<void> {
  return exclusive(async () => {
    await db.run('INSERT OR IGNORE INTO sync_meta (user_id, company_id, protocol_version) VALUES (?, ?, \'1.0\')', [scope.userId, scope.companyId]);
    for (const column of ['device_id', 'bootstrap_json', 'last_bootstrap_at'] as const) {
      if (change[column] !== undefined) {
        await db.run(`UPDATE sync_meta SET ${column} = ? WHERE user_id = ? AND company_id = ?`, [change[column] ?? null, scope.userId, scope.companyId]);
      }
    }
  });
}
