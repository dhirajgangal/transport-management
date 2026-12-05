import type { ApiCaller } from '@/api/client';
import type { SqlExecutor } from '@/database/migrate';
import { exclusive, type Scope } from '@/sync/outbox';

/** The tracking session this phone is running. `stopping` means no more points; the server is still to be told. */
export type TrackingState = { user_id: number; company_id: number; device_id: number; session_id: number; trip_id: number; vehicle_id: number; stopping: number };

export type Fix = { latitude: number; longitude: number; accuracy: number | null; speed: number | null; heading: number | null; altitude: number | null; timestamp: number };

const BATCH = 100;

/** Lets sign-out and company switching skip the location modules when nothing is being shared. */
export const trackingFlag = { active: false };

export async function readState(db: SqlExecutor): Promise<TrackingState | null> {
  const state = (await db.all<TrackingState>('SELECT * FROM gps_state WHERE id = 1'))[0] ?? null;
  trackingFlag.active = state !== null;
  return state;
}

export function writeState(db: SqlExecutor, state: TrackingState): Promise<void> {
  trackingFlag.active = true;
  return exclusive(() => db.run(
    `INSERT OR REPLACE INTO gps_state (id, user_id, company_id, device_id, session_id, trip_id, vehicle_id, stopping) VALUES (1, ?, ?, ?, ?, ?, ?, ?)`,
    [state.user_id, state.company_id, state.device_id, state.session_id, state.trip_id, state.vehicle_id, state.stopping],
  ));
}

export function clearState(db: SqlExecutor): Promise<void> {
  trackingFlag.active = false;
  return exclusive(() => db.run('DELETE FROM gps_state'));
}

/** The server refuses negative speed and headings outside a circle; devices report -1 for "unknown". */
export function pointPayload(uuid: string, fix: Fix): Record<string, unknown> {
  const within = (value: number | null, max: number) => (value !== null && value >= 0 && value <= max ? value : null);
  return {
    client_location_uuid: uuid,
    latitude: fix.latitude,
    longitude: fix.longitude,
    recorded_at: new Date(fix.timestamp).toISOString(),
    horizontal_accuracy_m: within(fix.accuracy, 5000),
    speed_mps: within(fix.speed, 1000),
    heading_deg: within(fix.heading, 360),
    altitude_m: fix.altitude,
  };
}

/** Stored once as text and sent unchanged on every retry; the server compares its hash. */
export function queuePoint(db: SqlExecutor, state: TrackingState, uuid: string, fix: Fix): Promise<void> {
  return exclusive(() => db.run(
    `INSERT OR IGNORE INTO gps_outbox (client_location_uuid, user_id, company_id, payload_json, session_id, state) VALUES (?, ?, ?, ?, ?, 'pending')`,
    [uuid, state.user_id, state.company_id, JSON.stringify(pointPayload(uuid, fix)), String(state.session_id)],
  ));
}

export async function pendingPoints(db: SqlExecutor, scope: Scope): Promise<number> {
  const rows = await db.all<{ n: number }>('SELECT count(*) AS n FROM gps_outbox WHERE user_id = ? AND company_id = ?', [scope.userId, scope.companyId]);
  return Number(rows[0]?.n ?? 0);
}

export function dropPoints(db: SqlExecutor, scope: Scope): Promise<void> {
  return exclusive(() => db.run('DELETE FROM gps_outbox WHERE user_id = ? AND company_id = ?', [scope.userId, scope.companyId]));
}

const code = (error: unknown) => String((error as { code?: unknown } | null)?.code ?? '');

/**
 * Sends waiting points for one signed-in user and company, oldest session first. Any answer for a
 * point is final. Returns true when the server says a session no longer takes new positions.
 */
export async function flushPoints(db: SqlExecutor, api: ApiCaller, scope: Scope, deviceId: number, isCurrent: () => boolean): Promise<{ ended: number[] }> {
  const ended: number[] = [];
  const mine = [scope.userId, scope.companyId];
  for (;;) {
    if (!isCurrent()) return { ended };
    const rows = await db.all<{ client_location_uuid: string; payload_json: string; session_id: string }>(
      `SELECT client_location_uuid, payload_json, session_id FROM gps_outbox WHERE user_id = ? AND company_id = ? ORDER BY rowid LIMIT ${BATCH}`,
      mine,
    );
    const first = rows[0];
    if (!first) return { ended };
    const batch = rows.filter((row) => row.session_id === first.session_id);
    let done = batch.map((row) => row.client_location_uuid);
    try {
      const response = await api.request<{ results: { client_location_uuid: string; status: string; reject_code?: string }[] }>({
        method: 'POST',
        path: '/gps/locations/batch',
        headers: { 'X-Sync-Device-Id': String(deviceId) },
        body: { session_id: Number(first.session_id), points: batch.map((row) => JSON.parse(row.payload_json) as unknown) },
      });
      done = response.data.results.map((result) => result.client_location_uuid);
      if (response.data.results.some((result) => result.reject_code === 'gps_session_not_accepting')) ended.push(Number(first.session_id));
    } catch (error) {
      // These can never be accepted: consent was withdrawn or the session is gone. Anything else waits.
      if (!['gps_consent_required', 'gps_session_not_found', 'gps_device_mismatch'].includes(code(error))) throw error;
      ended.push(Number(first.session_id));
    }
    if (!isCurrent() || done.length === 0) return { ended };
    await exclusive(async () => {
      for (const uuid of done) await db.run('DELETE FROM gps_outbox WHERE client_location_uuid = ? AND user_id = ? AND company_id = ?', [uuid, ...mine]);
    });
  }
}
