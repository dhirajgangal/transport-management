import type { ApiCaller } from '@/api/client';
import type { SqlExecutor } from '@/database/migrate';
import {
  discardedReceipts,
  forgetReceipt,
  markEntry,
  markReceiptStored,
  listQueue,
  pruneApplied,
  readMeta,
  receiptsToUpload,
  recordResult,
  writeMeta,
  type Scope,
} from '@/sync/outbox';
import { orderForPush, type PushResult } from '@/sync/protocol';

export type SyncDeps = {
  db: SqlExecutor;
  api: ApiCaller;
  scope: Scope;
  /** False once the signed-in user or company has changed; nothing more is read or written. */
  isCurrent: () => boolean;
  device: () => Promise<{ uuid: string; platform: string }>;
  now?: () => string;
};

export type SyncOutcome = { applied: number; refused: number };

const errorCode = (error: unknown): string => String((error as { code?: unknown } | null)?.code ?? '');
const errorKind = (error: unknown): string => String((error as { kind?: unknown } | null)?.kind ?? '');
const errorText = (error: unknown): string => String((error as { message?: unknown } | null)?.message ?? '');

export async function deviceId(deps: SyncDeps): Promise<number> {
  const meta = await readMeta(deps.db, deps.scope);
  if (meta?.device_id) return meta.device_id;
  const device = await deps.device();
  const response = await deps.api.request<{ device: { id: number } }>({
    method: 'POST',
    path: '/sync/devices',
    body: { device_uuid: device.uuid, device_name: 'TransportPro', platform: device.platform },
  });
  await writeMeta(deps.db, deps.scope, { device_id: response.data.device.id });
  return response.data.device.id;
}

/** Sends stored receipts first, so an entry only ever names a receipt the server already holds. */
async function uploadReceipts(deps: SyncDeps, device: number): Promise<void> {
  for (const receipt of await receiptsToUpload(deps.db, deps.scope)) {
    if (!deps.isCurrent() || !receipt.bytes) return;
    const form = new FormData();
    const bytes = receipt.bytes;
    form.append('file', { name: receipt.file_name, type: receipt.mime_type, bytes: async () => bytes } as unknown as Blob);
    form.append('client_attachment_uuid', receipt.client_attachment_uuid);
    form.append('checksum_sha256', receipt.checksum);
    form.append('purpose', receipt.purpose);
    form.append('sync_device_id', String(device));
    try {
      await deps.api.request({ method: 'POST', path: '/sync/attachments', formData: form, timeoutMs: 60000 });
    } catch (error) {
      // A file the server will never accept is shown against its entry; anything else is tried again.
      if (errorKind(error) !== 'validation') throw error;
      await markEntry(deps.db, deps.scope, receipt.operation_uuid, 'rejected', errorCode(error), errorText(error));
      continue;
    }
    if (!deps.isCurrent()) return;
    await markReceiptStored(deps.db, deps.scope, receipt.client_attachment_uuid);
  }
}

/** Tells the server to drop receipts of entries the user deleted. It keeps any file a record uses. */
async function removeDiscarded(deps: SyncDeps): Promise<void> {
  for (const receipt of await discardedReceipts(deps.db, deps.scope)) {
    if (!deps.isCurrent()) return;
    await deps.api.request({ method: 'DELETE', path: `/sync/attachments/${receipt.client_attachment_uuid}` });
    if (!deps.isCurrent()) return;
    await forgetReceipt(deps.db, deps.scope, receipt.client_attachment_uuid);
  }
}

async function push(deps: SyncDeps, device: number): Promise<SyncOutcome> {
  const outcome: SyncOutcome = { applied: 0, refused: 0 };
  const sent = new Set<string>();
  for (;;) {
    const queue = await listQueue(deps.db, deps.scope);
    const waiting = new Set((await receiptsToUpload(deps.db, deps.scope)).map((row) => row.operation_uuid));
    const batch = orderForPush(queue.filter((row) => !sent.has(row.operation_uuid) && !waiting.has(row.operation_uuid)));
    if (batch.length === 0 || !deps.isCurrent()) return outcome;
    const response = await deps.api.request<{ results: (PushResult & { result?: { message?: string } | null })[] }>({
      method: 'POST',
      path: '/sync/push',
      timeoutMs: 60000,
      body: {
        sync_device_id: device,
        operations: batch.map((row) => ({
          operation_uuid: row.operation_uuid,
          operation_type: row.operation_type,
          client_entity_uuid: row.client_entity_uuid,
          depends_on_operation_uuid: row.depends_on_operation_uuid,
          payload: JSON.parse(row.payload_json) as unknown,
        })),
      },
    });
    // An answer for a previous identity is dropped. The rows stay pending and are safe to send again.
    if (!deps.isCurrent()) return outcome;
    for (const result of response.data.results) {
      await recordResult(deps.db, deps.scope, { ...result, message: result.result?.message ?? null });
      if (result.status === 'applied') outcome.applied += 1;
      if (result.status === 'rejected' || result.status === 'conflict') outcome.refused += 1;
    }
    for (const row of batch) sent.add(row.operation_uuid);
  }
}

/** Refreshes the choices offered on offline forms. Unsent entries are not touched. */
export async function refreshBootstrap(deps: SyncDeps, device: number): Promise<void> {
  const response = await deps.api.request<Record<string, unknown>>({ method: 'GET', path: `/sync/bootstrap?sync_device_id=${device}` });
  if (!deps.isCurrent()) return;
  await writeMeta(deps.db, deps.scope, { bootstrap_json: JSON.stringify(response.data), last_bootstrap_at: (deps.now ?? (() => new Date().toISOString()))() });
}

export async function runSync(deps: SyncDeps): Promise<SyncOutcome> {
  const attempt = async () => {
    const device = await deviceId(deps);
    await removeDiscarded(deps);
    await uploadReceipts(deps, device);
    const outcome = await push(deps, device);
    if (deps.isCurrent()) {
      await pruneApplied(deps.db, deps.scope);
      await refreshBootstrap(deps, device);
    }
    return outcome;
  };
  try {
    return await attempt();
  } catch (error) {
    // The server no longer knows this device id: register again once. A revoked device stays revoked.
    if (errorKind(error) !== 'not_found' || !deps.isCurrent()) throw error;
    await writeMeta(deps.db, deps.scope, { device_id: null });
    return attempt();
  }
}
