/// <reference types="jest" />
import { createApiClient } from '@/api/client';
import { classifyHttpError, shouldEndSession } from '@/api/errors';
import { canReadStatement } from '@/features/accounting/contract';
import { privateAttachmentCacheNames } from '@/features/operations/contract';
import { activateCompanyNamespaceSql } from '@/database/schema';
import { getActiveCompanyId } from '@/api/companyContext';
import {
  attachmentTempName,
  runAttachmentDownload,
} from '@/features/documents/attachmentLifecycle';
import { createOfflineRepository } from '@/database/repository';
import type { SqlExecutor } from '@/database/migrate';
import { quarantinePendingSql } from '@/stores/sessionStore';
import {
  appQueryClient,
  beginRequest,
  commitIdentity,
  currentIdentity,
  endRequest,
  isCurrentGeneration,
  isIdentityChanged,
  isProtectedWorkPaused,
  pauseProtectedWork,
  publicKey,
  releaseProtectedWork,
  reportSessionExpired,
  resetIdentityBoundaryForTests,
  setSessionExpiryHandler,
  subscribeIdentity,
  tenantKey,
  transitionIdentity,
} from '@/session/identityBoundary';

afterEach(() => {
  resetIdentityBoundaryForTests();
});

describe('query key factory', () => {
  it('partitions tenant keys by user and company and never accepts a token argument pattern', () => {
    const keyA = tenantKey({ userId: 1, companyId: 10 }, 'statement', 'payment', 42);
    const keyB = tenantKey({ userId: 2, companyId: 10 }, 'statement', 'payment', 42);
    const keyC = tenantKey({ userId: 1, companyId: 20 }, 'statement', 'payment', 42);
    expect(keyA).toEqual(['tenant', 1, 10, 'statement', 'payment', 42]);
    expect(keyA).not.toEqual(keyB);
    expect(keyA).not.toEqual(keyC);
    expect(publicKey('health')).toEqual(['public', 'health']);
    expect(JSON.stringify(keyA)).not.toContain('Bearer');
  });
});

describe('identity transition cache isolation', () => {
  it.each(['diesel', 'expense'])('erases previously successful %s data after a denied refetch', async resource => {
    const queryKey = tenantKey({ userId: 1, companyId: 10 }, resource);
    const options = { queryKey, meta: { entryScreen: 'focused-screen' } };
    await appQueryClient.fetchQuery({ ...options, queryFn: async () => ({ amount: '123.45' }) });
    const denied = { kind: 'forbidden', status: 403 };
    await expect(appQueryClient.fetchQuery({ ...options, queryFn: async () => { throw denied; } })).rejects.toEqual(denied);
    expect(appQueryClient.getQueryData(queryKey)).toBeUndefined();
    expect(appQueryClient.getQueryState(queryKey)?.error).toEqual(denied);
  });

  it('clears user A tenant data so user B cannot read it from the same QueryClient', async () => {
    transitionIdentity({ userId: 1, companyId: 10 });
    const keyA = tenantKey({ userId: 1, companyId: 10 }, 'statement', 'fastag', 7);
    appQueryClient.setQueryData(keyA, { calculated_balance: '9999.00' });
    expect(appQueryClient.getQueryData(keyA)).toEqual({ calculated_balance: '9999.00' });

    transitionIdentity({ userId: null, companyId: null });
    expect(appQueryClient.getQueryData(keyA)).toBeUndefined();

    transitionIdentity({ userId: 2, companyId: 10 });
    const keyB = tenantKey({ userId: 2, companyId: 10 }, 'statement', 'fastag', 7);
    expect(appQueryClient.getQueryData(keyB)).toBeUndefined();
    expect(appQueryClient.getQueryData(keyA)).toBeUndefined();
  });

  it('isolates company A from company B when resource ids collide', () => {
    const companyAKey = tenantKey({ userId: 5, companyId: 100 }, 'statement', 'fastag', 7);
    const companyBKey = tenantKey({ userId: 5, companyId: 200 }, 'statement', 'fastag', 7);
    expect(companyAKey).not.toEqual(companyBKey);
    appQueryClient.setQueryData(companyAKey, { calculated_balance: '4181.50' });
    appQueryClient.setQueryData(companyBKey, { calculated_balance: '7264.25' });
    expect(appQueryClient.getQueryData(companyAKey)).toEqual({ calculated_balance: '4181.50' });
    expect(appQueryClient.getQueryData(companyBKey)).toEqual({ calculated_balance: '7264.25' });

    transitionIdentity({ userId: 5, companyId: 200 });
    expect(appQueryClient.getQueryData(companyAKey)).toBeUndefined();
    expect(appQueryClient.getQueryData(companyBKey)).toBeUndefined();
  });

  it('keeps public queries across identity changes', () => {
    const health = publicKey('health');
    appQueryClient.setQueryData(health, { ok: true });
    transitionIdentity({ userId: 1, companyId: 1 });
    transitionIdentity({ userId: null, companyId: null });
    expect(appQueryClient.getQueryData(health)).toEqual({ ok: true });
  });
});

describe('delayed response and mutation protection', () => {
  it('rejects a response that finishes after logout', async () => {
    transitionIdentity({ userId: 1, companyId: 1 });
    let release!: (value: Response) => void;
    const gate = new Promise<Response>((resolve) => {
      release = resolve;
    });
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token-a',
      getCompanyId: () => '1',
      fetchImpl: async () => gate,
    });
    const pending = client.request({ method: 'GET', path: '/accounting/payment-accounts/1/statement' });
    transitionIdentity({ userId: null, companyId: null });
    release(
      new Response(JSON.stringify({ data: { opening_balance: '5000.00' } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    );
    await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
  });

  it('rejects a response that finishes after company switch', async () => {
    transitionIdentity({ userId: 1, companyId: 10 });
    let release!: (value: Response) => void;
    const gate = new Promise<Response>((resolve) => {
      release = resolve;
    });
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token-a',
      getCompanyId: () => String(currentIdentity().companyId),
      fetchImpl: async () => gate,
    });
    const pending = client.request({ method: 'GET', path: '/trips/9' });
    transitionIdentity({ userId: 1, companyId: 20 });
    release(
      new Response(JSON.stringify({ data: { trip: { id: 9, freight_amount: '12000.00' } } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    );
    await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
  });

  it('rejects a stale mutation callback generation after identity change', async () => {
    transitionIdentity({ userId: 1, companyId: 1 });
    const started = currentIdentity().generation;
    let release!: (value: Response) => void;
    const gate = new Promise<Response>((resolve) => {
      release = resolve;
    });
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token-a',
      getCompanyId: () => '1',
      fetchImpl: async () => gate,
    });
    const pending = client.request({
      method: 'POST',
      path: '/trip-expenses',
      body: { amount: '10.00' },
      idempotencyKey: '11111111-1111-4111-8111-111111111111',
    });
    transitionIdentity({ userId: 1, companyId: 2 });
    expect(isCurrentGeneration(started)).toBe(false);
    release(
      new Response(JSON.stringify({ data: { trip_expense: { id: 1 } } }), {
        status: 201,
        headers: { 'Content-Type': 'application/json' },
      }),
    );
    await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
    expect(isIdentityChanged({ code: 'identity_changed' })).toBe(true);
  });

  it('aborts in-flight controllers registered with beginRequest', () => {
    transitionIdentity({ userId: 1, companyId: 1 });
    const controller = new AbortController();
    const generation = beginRequest(controller);
    expect(generation).toBe(currentIdentity().generation);
    transitionIdentity({ userId: null, companyId: null });
    expect(controller.signal.aborted).toBe(true);
    endRequest(controller);
  });
});

describe('centralized 401 handling', () => {
  it('ends the session once for concurrent revoked-token 401 responses', async () => {
    transitionIdentity({ userId: 9, companyId: 3 });
    const calls: number[] = [];
    setSessionExpiryHandler((generation) => {
      calls.push(generation);
      transitionIdentity({ userId: null, companyId: null });
    });
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'revoked',
      getCompanyId: () => '3',
      fetchImpl: async () =>
        new Response(JSON.stringify({ error: { code: 'unauthenticated', message: 'Unauthenticated.' } }), {
          status: 401,
          headers: { 'Content-Type': 'application/json' },
        }),
    });
    const results = await Promise.allSettled([
      client.request({ method: 'GET', path: '/me' }),
      client.request({ method: 'GET', path: '/trips' }),
      client.request({ method: 'GET', path: '/diesel-entries' }),
    ]);
    expect(results.every((item) => item.status === 'rejected')).toBe(true);
    expect(calls).toHaveLength(1);
    expect(currentIdentity().userId).toBeNull();
  });

  it('ignores an old-session 401 after a new login identity is active', async () => {
    transitionIdentity({ userId: 1, companyId: 1 });
    const oldGeneration = currentIdentity().generation;
    let release!: (value: Response) => void;
    const gate = new Promise<Response>((resolve) => {
      release = resolve;
    });
    const calls: number[] = [];
    setSessionExpiryHandler((generation) => {
      calls.push(generation);
    });
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token',
      getCompanyId: () => '1',
      fetchImpl: async () => gate,
    });
    const pending = client.request({ method: 'GET', path: '/trips' });
    transitionIdentity({ userId: 2, companyId: 5 });
    release(
      new Response(JSON.stringify({ error: { code: 'unauthenticated', message: 'Unauthenticated.' } }), {
        status: 401,
        headers: { 'Content-Type': 'application/json' },
      }),
    );
    await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
    reportSessionExpired(oldGeneration, classifyHttpError({
      status: 401,
      body: { error: { code: 'unauthenticated', message: 'Unauthenticated.' } },
    }));
    expect(calls).toHaveLength(0);
    expect(currentIdentity()).toMatchObject({ userId: 2, companyId: 5 });
  });

  it('does not end the session for ordinary 403 or 422 failures', async () => {
    transitionIdentity({ userId: 1, companyId: 1 });
    const calls: number[] = [];
    setSessionExpiryHandler(() => {
      calls.push(1);
    });
    const statuses = [403, 422] as const;
    for (const status of statuses) {
      const client = createApiClient({
        baseUrl: 'https://example.test',
        getToken: async () => 'token',
        getCompanyId: () => '1',
        fetchImpl: async () =>
          new Response(
            JSON.stringify({
              error: {
                code: status === 403 ? 'forbidden' : 'validation',
                message: status === 403 ? 'Forbidden' : 'Invalid',
              },
            }),
            { status, headers: { 'Content-Type': 'application/json' } },
          ),
      });
      await expect(client.request({ method: 'GET', path: '/x' })).rejects.toMatchObject({
        kind: status === 403 ? 'forbidden' : 'validation',
      });
    }
    expect(calls).toHaveLength(0);
    expect(currentIdentity().userId).toBe(1);
    expect(shouldEndSession(classifyHttpError({ status: 403, body: { error: { code: 'forbidden' } } }))).toBe(false);
    expect(shouldEndSession(classifyHttpError({ status: 422, body: { error: { code: 'validation' } } }))).toBe(false);
  });

  it('does not treat login credential validation as an authenticated session expiry', () => {
    resetIdentityBoundaryForTests();
    const calls: number[] = [];
    setSessionExpiryHandler(() => {
      calls.push(1);
    });
    reportSessionExpired(
      0,
      classifyHttpError({
        status: 401,
        body: { error: { code: 'unauthenticated', message: 'bad credentials' } },
      }),
    );
    expect(calls).toHaveLength(0);
  });
});

describe('statement and driver authorization', () => {
  it('denies drivers and unauthorized roles from statement kinds', () => {
    expect(canReadStatement('payment', [])).toBe(false);
    expect(canReadStatement('fastag', ['diesel.manage.own'])).toBe(false);
    expect(canReadStatement('capital', ['trips.read.own'])).toBe(false);
    expect(canReadStatement('payment', ['accounting.read'])).toBe(true);
    expect(canReadStatement('fastag', ['fastag.read'])).toBe(true);
    expect(canReadStatement('capital', ['capital.manage'])).toBe(true);
  });

  it('keeps statement query disabled for unauthorized identities so cached balances cannot render', () => {
    transitionIdentity({ userId: 4, companyId: 8 });
    const key = tenantKey({ userId: 4, companyId: 8 }, 'statement', 'fastag', 7);
    appQueryClient.setQueryData(key, { calculated_balance: '2500.00' });
    expect(canReadStatement('fastag', ['trips.read.own'])).toBe(false);
    transitionIdentity({ userId: null, companyId: null });
    expect(appQueryClient.getQueryData(key)).toBeUndefined();
  });
});

describe('identity and company header stay together', () => {
  it('commits the company header before subscribers run and blocks protected calls while paused', async () => {
    transitionIdentity({ userId: 1, companyId: 10 });
    const seen: { header: string | null; companyId: number | null; paused: boolean }[] = [];
    const unsubscribe = subscribeIdentity(() => {
      seen.push({
        header: getActiveCompanyId(),
        companyId: currentIdentity().companyId,
        paused: isProtectedWorkPaused(),
      });
    });
    pauseProtectedWork();
    let fetched = false;
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token-a',
      getCompanyId: () => getActiveCompanyId(),
      fetchImpl: async () => {
        fetched = true;
        return new Response(JSON.stringify({ data: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      },
    });
    await expect(client.request({ method: 'GET', path: '/trips' })).rejects.toMatchObject({ code: 'identity_changed' });
    expect(fetched).toBe(false);

    commitIdentity({ userId: 1, companyId: 20 });
    expect(seen.at(-1)).toEqual({ header: '20', companyId: 20, paused: true });
    expect(getActiveCompanyId()).toBe('20');
    expect(currentIdentity().companyId).toBe(20);
    unsubscribe();
    releaseProtectedWork();
  });

  it('rejects a request whose company header does not match the signed-in company', async () => {
    transitionIdentity({ userId: 1, companyId: 10 });
    let fetched = false;
    const client = createApiClient({
      baseUrl: 'https://example.test',
      getToken: async () => 'token-a',
      getCompanyId: () => '20',
      fetchImpl: async () => {
        fetched = true;
        return new Response(JSON.stringify({ data: { calculated_balance: '1.00' } }), { status: 200 });
      },
    });
    await expect(client.request({ method: 'GET', path: '/accounting/fastag-accounts/7/statement' })).rejects.toMatchObject({
      code: 'identity_changed',
    });
    expect(fetched).toBe(false);
    expect(currentIdentity()).toMatchObject({ userId: 1, companyId: 10 });
  });
});

describe('private attachment identity', () => {
  it('does not open a download that finishes after logout and removes the temp file', async () => {
    transitionIdentity({ userId: 4, companyId: 8 });
    const removed: string[] = [];
    let shared = false;
    let release!: (value: { status: number; uri: string }) => void;
    const pending = runAttachmentDownload({
      attachmentId: 15,
      url: 'https://example.test/attachments/15/download',
      headers: { Accept: '*/*' },
      cacheDirectory: 'file://cache/',
      nonce: 'late',
      download: (_url, destination, _headers, registerCancel) => new Promise((resolve) => {
        registerCancel(() => undefined);
        release = () => resolve({ status: 200, uri: destination });
      }),
      remove: async (uri) => {
        removed.push(uri);
      },
      share: async () => {
        shared = true;
      },
    });
    const tempName = attachmentTempName(currentIdentity(), 15, 'late');
    transitionIdentity({ userId: null, companyId: null });
    release({ status: 200, uri: `file://cache/${tempName}` });
    await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
    expect(shared).toBe(false);
    expect(removed).toEqual([`file://cache/${tempName}`]);
  });

  it('cancels an in-flight download when the company changes and does not share it', async () => {
    transitionIdentity({ userId: 4, companyId: 8 });
    let cancelCalls = 0;
    const removed: string[] = [];
    let shared = false;
    const pendingCancel = runAttachmentDownload({
      attachmentId: 16,
      url: 'https://example.test/attachments/16/download',
      headers: { Accept: '*/*' },
      cacheDirectory: 'file://cache/',
      nonce: 'switch-2',
      download: (_url, _destination, _headers, registerCancel) => new Promise((_resolve, reject) => {
        registerCancel(() => {
          cancelCalls += 1;
          reject(new Error('cancelled'));
        });
      }),
      remove: async (uri) => {
        removed.push(uri);
      },
      share: async () => {
        shared = true;
      },
    });
    transitionIdentity({ userId: 4, companyId: 9 });
    await expect(pendingCancel).rejects.toThrow('cancelled');
    expect(cancelCalls).toBe(1);
    expect(shared).toBe(false);
    expect(removed.some((uri) => uri.includes('attachment-tmp-'))).toBe(true);
  });
});

describe('pending operations and attachments', () => {
  it('preserves pending rows with UPDATE quarantine and reactivation, never DELETE', () => {
    const sql = activateCompanyNamespaceSql(11, 22);
    expect(sql.every((item) => item.sql.startsWith('UPDATE '))).toBe(true);
    expect(sql.every((item) => !item.sql.toLowerCase().includes('delete'))).toBe(true);
    expect(sql.some((item) => item.sql.includes('quarantined = 0') && item.params.includes(22))).toBe(true);
    expect(sql.some((item) => item.sql.includes('quarantined = 1') && item.params.includes(22))).toBe(true);
  });

  it('isolates private attachment cache names for cleanup', () => {
    expect(privateAttachmentCacheNames(['attachment-9', 'other', 'attachment-12'])).toEqual([
      'attachment-9',
      'attachment-12',
    ]);
  });

  it('quarantines and reactivates pending rows without deleting them or showing another company', async () => {
    const rows: { table: 'operations' | 'attachments'; user_id: number; company_id: number; quarantined: number; marker: string }[] = [
      { table: 'operations', user_id: 1, company_id: 10, quarantined: 0, marker: 'synthetic-marker-a' },
      { table: 'operations', user_id: 1, company_id: 20, quarantined: 0, marker: 'synthetic-marker-b' },
      { table: 'operations', user_id: 2, company_id: 10, quarantined: 0, marker: 'synthetic-marker-other' },
      { table: 'attachments', user_id: 1, company_id: 10, quarantined: 0, marker: 'synthetic-file-a' },
    ];
    const apply = (sql: string, params: (string | number | null)[] = []) => {
      const userId = Number(params[0]);
      const companyId = Number(params[1]);
      const touch = (table: 'operations' | 'attachments', predicate: (row: (typeof rows)[number]) => boolean, quarantined: number) => {
        if (!sql.includes(table === 'operations' ? 'pending_operations' : 'pending_attachments')) {
          return false;
        }
        for (const row of rows) {
          if (row.table === table && predicate(row)) {
            row.quarantined = quarantined;
          }
        }
        return true;
      };
      if (sql.includes('company_id != ?')) {
        touch('operations', (row) => row.user_id === userId && row.company_id !== companyId, 1);
        touch('attachments', (row) => row.user_id === userId && row.company_id !== companyId, 1);
        return;
      }
      if (sql.includes('quarantined = 0')) {
        touch('operations', (row) => row.user_id === userId && row.company_id === companyId, 0);
        touch('attachments', (row) => row.user_id === userId && row.company_id === companyId, 0);
        return;
      }
      if (sql.includes('quarantined = 1')) {
        touch('operations', (row) => row.user_id === userId && row.company_id === companyId, 1);
        touch('attachments', (row) => row.user_id === userId && row.company_id === companyId, 1);
      }
    };
    const db: SqlExecutor = {
      async exec() {
        return undefined;
      },
      async run(sql, params) {
        apply(sql, params);
      },
      async all<T>(_sql: string, params: (string | number | null)[] = []): Promise<T[]> {
        const userId = Number(params[0]);
        const companyId = Number(params[1]);
        return rows
          .filter((row) => row.table === 'operations' && row.user_id === userId && row.company_id === companyId && row.quarantined === 0)
          .map((row) => ({ operation_uuid: row.marker, operation_type: 'marker', state: 'pending', payload_json: '{"marker":"synthetic"}' })) as T[];
      },
    };
    const repository = createOfflineRepository(db);
    for (const statement of quarantinePendingSql(1, 10)) {
      await db.run(statement.sql, statement.params);
    }
    expect(await repository.listActivePending(1, 10)).toEqual([]);
    expect(await repository.listActivePending(1, 20)).toHaveLength(1);
    expect(await repository.listActivePending(2, 10)).toHaveLength(1);
    await repository.activateCompany(1, 10);
    expect(await repository.listActivePending(1, 10)).toHaveLength(1);
    expect(await repository.listActivePending(1, 20)).toEqual([]);
    expect(rows).toHaveLength(4);
    expect(rows.some((row) => row.marker === 'synthetic-file-a' && row.quarantined === 0)).toBe(true);
  });
});
