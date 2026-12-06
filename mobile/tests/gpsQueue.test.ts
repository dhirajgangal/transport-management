import { migrate, type SqlExecutor, type SqlValue } from '@/database/migrate';
import { flushPoints, pendingPoints, pointPayload, queuePoint, readState, writeState } from '@/gps/queue';
import { project } from '@/features/tracking/RouteMap';

const { DatabaseSync } = jest.requireActual('node:sqlite') as {
  DatabaseSync: new (path: string) => { exec(sql: string): void; prepare(sql: string): { run(...p: SqlValue[]): void; all(...p: SqlValue[]): unknown[] } };
};

async function database(): Promise<SqlExecutor> {
  const raw = new DatabaseSync(':memory:');
  const db: SqlExecutor = {
    async exec(sql) { raw.exec(sql); },
    async run(sql, params = []) { raw.prepare(sql).run(...params); },
    async all<T>(sql: string, params: SqlValue[] = []) { return raw.prepare(sql).all(...params) as T[]; },
  };
  await migrate(db, '2026-12-04T00:00:00Z');
  return db;
}

const fix = { latitude: 23, longitude: 72, accuracy: 5, speed: -1, heading: 400, altitude: null, timestamp: 0 };
const state = { user_id: 1, company_id: 10, device_id: 5, session_id: 7, trip_id: 3, vehicle_id: 2, stopping: 0 };

test('points survive a failed send, go once, and never cross companies', async () => {
  const db = await database();
  await writeState(db, state);
  expect(await readState(db)).toMatchObject({ session_id: 7 });
  await queuePoint(db, state, 'p1', fix);
  await queuePoint(db, state, 'p1', fix);
  const mine = { userId: 1, companyId: 10 };
  const other = { userId: 1, companyId: 20 };
  const sent: unknown[] = [];
  let fail = true;
  const api = {
    async request<T>(request: { body?: unknown }) {
      sent.push(request.body);
      if (fail) throw { kind: 'network' };
      return { data: { results: [{ client_location_uuid: 'p1', status: 'duplicate' }] } as T, meta: null, requestId: null };
    },
  };
  await expect(flushPoints(db, api, mine, 5, () => true)).rejects.toMatchObject({ kind: 'network' });
  await flushPoints(db, api, other, 5, () => true);
  expect(await pendingPoints(db, mine)).toBe(1);
  fail = false;
  await flushPoints(db, api, mine, 5, () => true);
  expect(await pendingPoints(db, mine)).toBe(0);
  // The retry carried the same bytes as the first attempt.
  expect(JSON.stringify(sent[1])).toBe(JSON.stringify(sent[0]));
});

test('unknown speed and heading are sent as empty, and one position sits in the middle of the map', () => {
  expect(pointPayload('p', fix)).toMatchObject({ speed_mps: null, heading_deg: null });
  expect(project([{ latitude: 23, longitude: 72 }], 300, 200)).toEqual([{ x: 150, y: 100 }]);
});
