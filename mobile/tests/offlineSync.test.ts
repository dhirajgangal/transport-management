import { migrate, type SqlExecutor, type SqlValue } from '@/database/migrate';
import { buildEntry, tripsAfterQueue, type EntryValues } from '@/features/offline/buildEntry';
import { runSync, type SyncDeps } from '@/sync/engine';
import { CORRECTED_CODE, correctEntry, discardEntry, discardedReceipts, listQueue, markReceiptStored, queueEntry, retryEntry, type QueueRow, type Scope } from '@/sync/outbox';
import { correctableAction, refusalField, refusalKey, stateKey, valuesFromEntry } from '@/features/offline/entryPresentation';

// The queue runs on real SQLite here. Encryption itself can only be proved on a device.
const { DatabaseSync } = jest.requireActual('node:sqlite') as {
  DatabaseSync: new (path: string) => { exec(sql: string): void; prepare(sql: string): { run(...p: SqlValue[]): void; all(...p: SqlValue[]): unknown[] } };
};

async function database(): Promise<SqlExecutor> {
  const raw = new DatabaseSync(':memory:');
  const db: SqlExecutor = {
    async exec(sql) {
      raw.exec(sql);
    },
    async run(sql, params = []) {
      raw.prepare(sql).run(...params);
    },
    async all<T>(sql: string, params: SqlValue[] = []) {
      return raw.prepare(sql).all(...params) as T[];
    },
  };
  await migrate(db, '2026-12-04T00:00:00Z');
  return db;
}

const a: Scope = { userId: 1, companyId: 10 };
const b: Scope = { userId: 1, companyId: 20 };

const entry = (db: SqlExecutor, scope: Scope, uuid: string, extra: Partial<Parameters<typeof queueEntry>[2]> = {}) =>
  queueEntry(db, scope, { operationUuid: uuid, clientEntityUuid: `e-${uuid}`, type: 'trip_expense.create', payload: { amount: '10.00' }, createdAt: uuid, ...extra });

/** A server that stores each operation id once, and can lose its first push reply. */
function server(options: { loseFirstReply?: boolean; refuse?: boolean } = {}) {
  const stored = new Map<string, string>();
  const pushes: { operation_uuid: string; payload: unknown }[][] = [];
  const uploads: number[] = [];
  let lose = options.loseFirstReply ?? false;
  const api = {
    async request<T>(request: { path: string; body?: unknown }) {
      let data: unknown = {};
      if (request.path === '/sync/devices') data = { device: { id: 5 } };
      if (request.path === '/sync/attachments') uploads.push(1);
      if (request.path === '/sync/push') {
        const operations = (request.body as { operations: { operation_uuid: string; payload: unknown }[] }).operations;
        pushes.push(operations);
        const results = operations.map((op) => {
          const replayed = stored.has(op.operation_uuid);
          if (!replayed) stored.set(op.operation_uuid, options.refuse ? 'rejected' : 'applied');
          return { operation_uuid: op.operation_uuid, status: stored.get(op.operation_uuid), replayed };
        });
        if (lose) {
          lose = false;
          throw { kind: 'network', message: 'lost' };
        }
        data = { results };
      }
      return { data: data as T, meta: null, requestId: null };
    },
  };
  return { api, stored, pushes, uploads };
}

const deps = (db: SqlExecutor, api: SyncDeps['api'], scope = a): SyncDeps => ({ db, api, scope, isCurrent: () => true, device: async () => ({ uuid: 'd', platform: 'android' }) });

describe('offline outbox', () => {
  it('resends the identical operation after a lost reply and records it once', async () => {
    const db = await database();
    const remote = server({ loseFirstReply: true });
    await entry(db, a, 'op-1', { receipt: { uuid: 'r-1', bytes: new Uint8Array([1, 2]), checksum: 'c', name: 'r.jpg', mimeType: 'image/jpeg', purpose: 'expense_receipt' } });
    await expect(runSync(deps(db, remote.api))).rejects.toMatchObject({ kind: 'network' });
    expect((await listQueue(db, a))[0]?.state).toBe('pending');
    await runSync(deps(db, remote.api));
    expect(remote.stored.size).toBe(1);
    expect(remote.pushes[1]).toEqual(remote.pushes[0]);
    expect(remote.uploads).toHaveLength(1);
    expect((await listQueue(db, a))[0]?.state).toBe('applied');
  });

  it('never sends or shows another company’s entries', async () => {
    const db = await database();
    const remote = server();
    await entry(db, a, 'op-a');
    await entry(db, b, 'op-b');
    await runSync(deps(db, remote.api, b));
    expect(remote.pushes.flat().map((op) => op.operation_uuid)).toEqual(['op-b']);
    expect((await listQueue(db, a))[0]?.state).toBe('pending');
    expect(await listQueue(db, { userId: 2, companyId: 10 })).toEqual([]);
  });

  it('keeps a refused entry refused and resends it only under a new id', async () => {
    const db = await database();
    const remote = server({ refuse: true });
    await entry(db, a, 'op-1');
    await runSync(deps(db, remote.api));
    await runSync(deps(db, remote.api));
    expect(remote.pushes).toHaveLength(1);
    expect((await listQueue(db, a))[0]?.state).toBe('rejected');
    await retryEntry(db, a, 'op-1', 'op-2');
    expect((await listQueue(db, a))[0]).toMatchObject({ operation_uuid: 'op-2', client_entity_uuid: 'e-op-1', state: 'pending' });
  });

  it('corrects a refused entry with its receipt and sends it once under the same record id', async () => {
    const db = await database();
    const remote = server({ refuse: true });
    const receipt = { uuid: 'r-1', bytes: new Uint8Array([1]), checksum: 'c', name: 'r.jpg', mimeType: 'image/jpeg', purpose: 'diesel_receipt' };
    await entry(db, a, 'op-1', { type: 'diesel.create', payload: { vehicle_id: 1, fuel_pump_id: 2, litres: '50', rate_per_litre: '92.50', odometer_reading: '900' }, receipt });
    expect(await correctEntry(db, a, 'op-1', 'op-x', {})).toBe(false);
    await runSync(deps(db, remote.api));
    const refused = (await listQueue(db, a))[0] as QueueRow;
    expect(correctableAction(refused)).toBe('diesel');
    expect(valuesFromEntry(refused)).toMatchObject({ vehicleId: '1', pumpId: '2', litres: '50', rate: '92.50', odometer: '900' });

    expect(await correctEntry(db, a, 'op-1', 'op-2', { vehicle_id: 1, fuel_pump_id: 2, litres: '50', rate_per_litre: '92.50', odometer_reading: '1300' })).toBe(true);
    const corrected = (await listQueue(db, a))[0] as QueueRow;
    expect(corrected).toMatchObject({ operation_uuid: 'op-2', client_entity_uuid: 'e-op-1', state: 'pending', last_error_code: CORRECTED_CODE, attachments: 1 });
    expect(stateKey(corrected)).toBe('sync.state.corrected');
    expect(correctableAction(corrected)).toBeNull();
    // A second correction of the same refusal finds nothing to change.
    expect(await correctEntry(db, a, 'op-1', 'op-3', {})).toBe(false);
    expect(await listQueue(db, a)).toHaveLength(1);
  });

  it('names the field a refusal is about and never offers to edit an unclear outcome', () => {
    const row = (code: string, message = '') => ({ state: 'rejected', last_error_code: code, error_message: message, operation_type: 'diesel.create' }) as QueueRow;
    expect(refusalField(row('odometer_too_low'))).toBe('odometer');
    expect(refusalKey(row('odometer_too_low'))).toBe('sync.why.odometerLow');
    expect(refusalField(row('sync_validation_failed', 'The litres must be more than 0.'))).toBe('litres');
    expect(correctableAction(row('sync_idempotency_payload_conflict'))).toBeNull();
    expect(correctableAction({ ...row('x'), state: 'conflict' })).toBeNull();
  });

  it('stops without recording anything when the identity changes mid-sync', async () => {
    const db = await database();
    const remote = server();
    await entry(db, a, 'op-1');
    await runSync({ ...deps(db, remote.api), isCurrent: () => remote.pushes.length === 0 });
    expect((await listQueue(db, a))[0]?.state).toBe('pending');
  });

  it('refuses money postings', async () => {
    const db = await database();
    await expect(entry(db, a, 'op-1', { type: 'trip_advance.create' as never })).rejects.toThrow();
  });

  it('chains a completion behind a queued start', async () => {
    const db = await database();
    await entry(db, a, 'op-1', { type: 'trip.start', payload: { trip_id: 3 } });
    const trips = tripsAfterQueue({ masters: { vehicles: [], expense_categories: [], fuel_pumps: [] }, trips: [{ id: 3, status: 'assigned', vehicle_id: 1, driver_id: 1 }] }, await listQueue(db, a));
    const values = { tripId: '3', odometer: '10' } as EntryValues;
    for (const key of ['vehicleId', 'pumpId', 'categoryId', 'litres', 'amount', 'date', 'name', 'description', 'notes', 'payment'] as const) values[key] = '';
    expect(buildEntry('trip', values, trips, new Date())).toEqual({ type: 'trip.complete', payload: { trip_id: 3, odometer_end: '10' }, dependsOn: 'op-1' });
  });
});

test('a trip created offline can be loaded, and a deleted entry asks the server to drop its receipt', async () => {
  const db = await database();
  const bootstrap = { masters: { vehicles: [], expense_categories: [], fuel_pumps: [] }, trips: [] };
  await queueEntry(db, a, { operationUuid: 'n1', clientEntityUuid: 'trip-uuid', type: 'trip.create', payload: { vehicle_id: 1, driver_id: 2 }, createdAt: '1' });
  const [local] = tripsAfterQueue(bootstrap, await listQueue(db, a));
  expect(local).toMatchObject({ status: 'assigned', dependsOn: 'n1', clientUuid: 'trip-uuid' });
  const values = { tripId: String(local!.id), origin: 'A', destination: 'B', notes: '' } as EntryValues;
  const full = Object.assign({ vehicleId: '', driverId: '', pumpId: '', categoryId: '', litres: '', odometer: '', amount: '', date: '', name: '', description: '', payment: 'cash', fullTank: false }, values);
  expect(buildEntry('load', full, [local!], new Date())).toMatchObject({ payload: { trip_client_entity_uuid: 'trip-uuid' }, dependsOn: 'n1' });

  const receipt = { uuid: 'r1', bytes: new Uint8Array([1]), checksum: 'c', name: 'r.jpg', mimeType: 'image/jpeg', purpose: 'expense_receipt' };
  await entry(db, a, 'x1', { receipt });
  await markReceiptStored(db, a, 'r1');
  await discardEntry(db, a, 'x1');
  expect(await discardedReceipts(db, b)).toHaveLength(0);
  expect(await discardedReceipts(db, a)).toEqual([{ client_attachment_uuid: 'r1' }]);
});

test('an offline diesel bill at a pump with no rate carries its own rate (UAT-013)', () => {
  const base = { tripId: '', vehicleId: '4', pumpId: '9', litres: '50', odometer: '1100', date: '2026-12-08', payment: 'cash', fullTank: false, notes: '' } as EntryValues;
  const withRate = buildEntry('diesel', { ...base, rate: '94.50' }, [], new Date());
  expect(withRate).toMatchObject({ type: 'diesel.create', payload: { fuel_pump_id: 9, litres: '50', rate_per_litre: '94.50' } });
  // A pump with a rate on file sends none: the server uses that day's rate.
  expect(buildEntry('diesel', { ...base, rate: '' }, [], new Date())).not.toHaveProperty('payload.rate_per_litre');
  expect(buildEntry('diesel', { ...base, rate: '94.555' }, [], new Date())).toEqual({ problem: 'sync.invalidNumber' });
});
