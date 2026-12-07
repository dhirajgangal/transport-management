import { migrate, type SqlExecutor, type SqlValue } from '@/database/migrate';
import { tripsAfterQueue } from '@/features/offline/buildEntry';
import { entrySummary, featureHeld, refusalKey } from '@/features/offline/entryPresentation';
import { heldFeatures, screenAllowed, screenBlocked } from '@/features/subscription/features';
import i18n from '@/i18n';
import { runSync, type SyncDeps } from '@/sync/engine';
import { listQueue, queueEntry } from '@/sync/outbox';

const { DatabaseSync } = jest.requireActual('node:sqlite') as {
  DatabaseSync: new (path: string) => { exec(sql: string): void; prepare(sql: string): { run(...p: SqlValue[]): void; all(...p: SqlValue[]): unknown[] } };
};

const enforced = (feature_codes: string[]) => ({ mode: 'enforced', allows_operational_access: true, feature_codes });

describe('plan features', () => {
  it('holds nothing back when the plan is not enforced, not known or locked', () => {
    expect(heldFeatures(undefined)).toBeNull();
    expect(heldFeatures({ mode: 'compatibility_open', allows_operational_access: true, feature_codes: [] })).toBeNull();
    expect(heldFeatures({ mode: 'enforced', allows_operational_access: false, feature_codes: [] })).toBeNull();
    expect(screenAllowed(null, '/(app)/diesel/new')).toBe(true);
  });

  it('closes the forms of a missing feature and leaves its records open', () => {
    const held = heldFeatures(enforced(['trips.manage']));
    for (const path of ['/(app)/diesel/new', '/expenses/new', '/vehicles/new', '/vehicles/4/edit', '/fuel/new', '/masters/vehicle-types/new', '/accounts/reports', '/accounts/entry?kind=loan']) {
      expect([path, screenAllowed(held, path)]).toEqual([path, false]);
    }
    for (const path of ['/trips/new', '/parties/new', '/diesel', '/diesel/4', '/expenses', '/accounts/journals', '/masters/locations/new', '/vehicles/4/odometer']) {
      expect([path, screenAllowed(held, path)]).toEqual([path, true]);
    }
  });

  it('needs both offline sync and the entry’s own feature to record offline', () => {
    expect(screenAllowed(['diesel.manage'], '/sync/new?type=diesel')).toBe(false);
    expect(screenAllowed(['sync.offline'], '/sync/new?type=diesel')).toBe(false);
    expect(screenAllowed(['sync.offline', 'diesel.manage'], '/sync/new?type=diesel')).toBe(true);
    // Starting or completing an existing trip needs no module.
    expect(screenAllowed(['sync.offline'], '/sync/new?type=trip')).toBe(true);
  });

  it('never covers the form that collects or pays money already owed', () => {
    expect(screenAllowed([], '/accounts/entry?kind=receipt')).toBe(false);
    expect(screenBlocked([], '/accounts/entry', { kind: 'receipt' })).toBe(false);
    expect(screenBlocked([], '/accounts/entry', { kind: 'payment' })).toBe(false);
    expect(screenBlocked([], '/accounts/entry', { kind: 'transfer' })).toBe(true);
  });
});

it('keeps an entry waiting while its feature is off and sends the same one again', async () => {
  const raw = new DatabaseSync(':memory:');
  const db: SqlExecutor = {
    async exec(sql) { raw.exec(sql); },
    async run(sql, params = []) { raw.prepare(sql).run(...params); },
    async all<T>(sql: string, params: SqlValue[] = []) { return raw.prepare(sql).all(...params) as T[]; },
  };
  await migrate(db, '2026-12-07T00:00:00Z');
  const scope = { userId: 1, companyId: 10 };
  await queueEntry(db, scope, { operationUuid: 'op-1', clientEntityUuid: 'e-1', type: 'diesel.create', payload: { trip_id: 24, litres: '10' }, createdAt: '1' });

  let included = false;
  const sent: string[] = [];
  const api = {
    async request<T>(request: { path: string; body?: unknown }) {
      let data: unknown = {};
      if (request.path === '/sync/devices') data = { device: { id: 5 } };
      if (request.path === '/sync/push') {
        const [op] = (request.body as { operations: { operation_uuid: string }[] }).operations;
        sent.push(op!.operation_uuid);
        data = { results: [included
          ? { operation_uuid: op!.operation_uuid, status: 'applied' }
          : { operation_uuid: op!.operation_uuid, status: 'failed', error_code: 'subscription_feature_denied' }] };
      }
      return { data: data as T, meta: null, requestId: null };
    },
  };
  const deps: SyncDeps = { db, api, scope, isCurrent: () => true, device: async () => ({ uuid: 'd', platform: 'android' }) };

  await runSync(deps);
  const [waiting] = await listQueue(db, scope);
  expect(waiting).toMatchObject({ state: 'pending', last_error_code: 'subscription_feature_denied' });
  expect(featureHeld(waiting!)).toBe(true);
  expect(refusalKey(waiting!)).toBe('sync.why.feature');

  included = true;
  await runSync(deps);
  expect(sent).toEqual(['op-1', 'op-1']);
  expect((await listQueue(db, scope))[0]?.state).toBe('applied');
});

it('names a trip by its number offline, not by its database id', async () => {
  const trips = [{ id: 24, trip_number: 'T2026120002', status: 'assigned', vehicle_id: 1, driver_id: 1 }];
  const bootstrap = { masters: { vehicles: [], expense_categories: [], fuel_pumps: [] }, trips };
  expect(tripsAfterQueue(bootstrap, [])[0]?.number).toBe('T2026120002');
  const row = { operation_type: 'trip_expense.create', payload_json: '{"trip_id":24}', attachments: 0 } as never;
  expect(entrySummary(i18n.t, row, trips)).toBe('T2026120002');
  // Choices saved by an older app version have no number yet.
  expect(entrySummary(i18n.t, row, [])).toContain('24');
});

it('explains an unavailable feature in all three languages', () => {
  for (const key of ['subscription.featureOff', 'sync.why.feature'] as const) {
    const texts = ['en', 'hi', 'gu'].map((lng) => i18n.t(key, { lng }));
    expect(new Set(texts).size).toBe(3);
    expect(texts).not.toContain(key);
  }
});
