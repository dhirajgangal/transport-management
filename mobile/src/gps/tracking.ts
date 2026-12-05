import * as Crypto from 'expo-crypto';
import * as Location from 'expo-location';
import * as TaskManager from 'expo-task-manager';

import { api } from '@/api/runtime';
import { appDatabaseExecutor, openAppDatabase } from '@/database/client';
import { clearState, flushPoints, queuePoint, readState, writeState, type TrackingState } from '@/gps/queue';
import i18n from '@/i18n';
import { useSessionStore } from '@/stores/sessionStore';
import { deviceId } from '@/sync/engine';
import { currentScope, deviceIdentity } from '@/sync/syncStore';

export const LOCATION_TASK = 'transportpro-trip-location';

export type StopReason = 'user_stopped' | 'trip_completed' | 'logout' | 'company_switch' | 'permission_revoked' | 'consent_withdrawn';

async function database() {
  await openAppDatabase();
  return appDatabaseExecutor();
}

/** Positions are collected only while the OS service runs; this ends it. */
export async function stopCollecting(): Promise<void> {
  if (await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK).catch(() => false)) {
    await Location.stopLocationUpdatesAsync(LOCATION_TASK).catch(() => undefined);
  }
}

const signedInAs = (state: TrackingState) => {
  const scope = currentScope();
  return scope !== null && scope.userId === state.user_id && scope.companyId === state.company_id;
};

/** Sends what is waiting and, if this session is over, tells the server. Safe to call at any time. */
async function send(state: TrackingState, reason: StopReason | null, allowDuringIdentityTransition = false): Promise<void> {
  const db = await database();
  if (!db || !signedInAs(state)) return;
  const caller = { request: <T,>(options: Parameters<typeof api.request>[0]) => api.request<T>({ ...options, allowDuringIdentityTransition }) };
  const scope = { userId: state.user_id, companyId: state.company_id };
  const { ended } = await flushPoints(db, caller, scope, state.device_id, () => signedInAs(state));
  if (ended.includes(state.session_id) && !state.stopping) {
    await stopCollecting();
    await clearState(db);
    return;
  }
  if (!state.stopping) return;
  try {
    await caller.request({ method: 'POST', path: `/gps/sessions/${state.session_id}/stop`, body: { reason: reason ?? 'user_stopped' } });
  } catch (error) {
    if ((error as { kind?: string }).kind !== 'not_found') throw error;
  }
  await clearState(db);
}

/**
 * Ends collection immediately. The server is told now when possible, otherwise by the next
 * `reconcileTracking` for the same user and company.
 */
export async function stopTracking(reason: StopReason, allowDuringIdentityTransition = false): Promise<void> {
  await stopCollecting();
  const db = await database();
  const state = db ? await readState(db) : null;
  if (!db || !state) return;
  const stopping = { ...state, stopping: 1 };
  await writeState(db, stopping);
  await send(stopping, reason, allowDuringIdentityTransition).catch(() => undefined);
}

async function tripFinishedOffline(state: TrackingState): Promise<boolean> {
  const db = await database();
  const rows = await db?.all<{ payload_json: string }>(
    `SELECT payload_json FROM pending_operations WHERE user_id = ? AND company_id = ? AND operation_type IN ('trip.complete', 'trip.cancel') AND state NOT IN ('rejected', 'conflict')`,
    [state.user_id, state.company_id],
  );
  return (rows ?? []).some((row) => Number((JSON.parse(row.payload_json) as { trip_id?: number }).trip_id) === state.trip_id);
}

/** Checks the reasons to stop, then sends anything waiting. */
export async function reconcileTracking(): Promise<void> {
  const db = await database();
  if (!db) return stopCollecting();
  const state = await readState(db);
  const scope = currentScope();
  if (!state) {
    await stopCollecting();
    // Points captured by an earlier session of this user and company may still be waiting.
    if (scope) {
      const waiting = await db.all<{ n: number }>('SELECT count(*) AS n FROM gps_outbox WHERE user_id = ? AND company_id = ?', [scope.userId, scope.companyId]);
      if (Number(waiting[0]?.n ?? 0) > 0) {
        const device = await deviceId({ db, api, scope, isCurrent: () => true, device: deviceIdentity });
        await flushPoints(db, api, scope, device, () => currentScope()?.companyId === scope.companyId);
      }
    }
    return;
  }
  // Another account or company is signed in: nothing is collected for the previous one.
  if (scope && !signedInAs(state)) return stopTracking('company_switch');
  if (!(await Location.getForegroundPermissionsAsync()).granted) return stopTracking('permission_revoked');
  if (await tripFinishedOffline(state)) return stopTracking('trip_completed');
  if (!signedInAs(state)) return;
  // The OS can drop the service (force stop, reboot). Resume it, or the screen would claim sharing while nothing is recorded.
  if (!state.stopping && !(await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK).catch(() => false))) {
    await startUpdates().catch(() => undefined);
  }
  const { data } = await api.request<{ session: { id: number; status: string } | null }>({ method: 'GET', path: '/gps/sessions/current' });
  if (!state.stopping && (data.session?.id !== state.session_id || data.session.status !== 'active')) {
    await stopCollecting();
    await send(state, null);
    await clearState(db);
    return;
  }
  await send(state, state.stopping ? 'user_stopped' : null);
}

function startUpdates(): Promise<void> {
  return Location.startLocationUpdatesAsync(LOCATION_TASK, {
    accuracy: Location.Accuracy.High,
    timeInterval: 15000,
    distanceInterval: 0,
    showsBackgroundLocationIndicator: true,
    foregroundService: { notificationTitle: i18n.t('track.notificationTitle'), notificationBody: i18n.t('track.notificationBody') },
  });
}

export type StartResult = 'started' | 'denied' | 'unavailable';

/** Asks for location permission, opens a server session for the trip and starts the OS service. */
export async function startTracking(trip: { id: number; vehicle_id: number }): Promise<StartResult> {
  const db = await database();
  const scope = currentScope();
  if (!db || !scope) return 'unavailable';
  if (!(await Location.requestForegroundPermissionsAsync()).granted) return 'denied';
  // Without "all the time" the visible foreground service still reports while the trip runs.
  await Location.requestBackgroundPermissionsAsync().catch(() => undefined);
  const device = await deviceId({ db, api, scope, isCurrent: () => true, device: deviceIdentity });
  const { data } = await api.request<{ session: { id: number } }>({
    method: 'POST',
    path: '/gps/sessions',
    headers: { 'X-Sync-Device-Id': String(device) },
    body: { vehicle_id: trip.vehicle_id, trip_id: trip.id, work_context: 'active_trip' },
  });
  await writeState(db, { user_id: scope.userId, company_id: scope.companyId, device_id: device, session_id: data.session.id, trip_id: trip.id, vehicle_id: trip.vehicle_id, stopping: 0 });
  try {
    await startUpdates();
  } catch (error) {
    await stopTracking('user_stopped');
    throw error;
  }
  return 'started';
}

// Must be defined at module scope so the OS can run it without any screen mounted.
TaskManager.defineTask<{ locations: Location.LocationObject[] }>(LOCATION_TASK, async ({ data, error }) => {
  if (error || !data) return;
  const db = await database();
  const state = db ? await readState(db) : null;
  const { user, active } = useSessionStore.getState();
  // No session, a stopped one, or somebody else signed in: collect nothing.
  if (!db || !state || state.stopping || (user && active && (user.id !== state.user_id || active.company.id !== state.company_id))) {
    await stopCollecting();
    return;
  }
  if (await tripFinishedOffline(state)) return stopTracking('trip_completed');
  for (const location of data.locations) {
    await queuePoint(db, state, Crypto.randomUUID(), { ...location.coords, timestamp: location.timestamp });
  }
  await send(state, null).catch(() => undefined);
});
