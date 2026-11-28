import { createApiClient } from '@/api/client';
import { classifyHttpError, parseRetryAfter, type ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import {
  checkSavedTransfer,
  discardSavedTransfer,
  loadSavedTransfer,
  removeUnreadableTransfer,
  resendSavedTransfer,
  sendNewTransfer,
  subscribeSavedTransfer,
  transferInputProblem,
  type PendingTransfer,
} from '@/features/accounting/pendingTransfer';
import { secureStore } from '@/security/secureStore';
import { currentIdentity, transitionIdentity } from '@/session/identityBoundary';
import { runGuardedMutation } from '@/session/mutationGuard';

// Only this map survives a simulated restart.
const mockValues = new Map<string, string>();
const mockServer = { url: 'http://10.0.2.2:8001/api/v1' };

jest.mock('@/config/env', () => ({ get apiBaseUrl() { return mockServer.url; } }));
jest.mock('@/api/runtime', () => ({ api: { request: jest.fn() } }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));

const request = jest.mocked(api.request);

function reply(data: unknown) {
  return { data, meta: null, requestId: null } as never;
}

function transferFor(body: PendingTransfer['body'], change: Record<string, unknown> = {}) {
  return {
    id: 1,
    company_id: currentIdentity().companyId,
    client_uuid: body.client_uuid,
    from_payment_account_id: body.from_payment_account_id,
    to_payment_account_id: body.to_payment_account_id,
    amount: Number(body.amount).toFixed(2),
    transfer_date: `${body.transfer_date}T00:00:00.000000Z`,
    ...change,
  };
}

/** An error as the real client classifies it from a status and a Laravel body. */
function http(status: number, body: unknown = {}, retryAfterSeconds?: number): ClassifiedError {
  const failure = classifyHttpError({ status, body });
  return retryAfterSeconds === undefined ? failure : { ...failure, retryAfterSeconds };
}

const apiError = (status: number, code: string, message = 'Server message.') => http(status, { success: false, error: { code, message } });
const store = jest.mocked(secureStore);
const details = { fromAccountId: '1', toAccountId: '2', amount: ' 16.00 ', date: '2026-11-28' };

type Sent = Parameters<typeof api.request>[0];

const cancelledError = apiError(409, 'transfer_cancelled');

/** The server's answer for whichever transfer was sent or asked about. */
async function confirmed(options: Sent) {
  const uuid = options.path.split('/')[3];
  const saved = [...mockValues.values()].map((value) => JSON.parse(value) as PendingTransfer).find((record) => record.body.client_uuid === uuid);
  const body = (options.body as PendingTransfer['body'] | undefined) ?? saved!.body;
  return reply({ transfer: transferFor(body) });
}

function useMemoryStore(target: typeof store) {
  target.get.mockReset().mockImplementation(async (key) => mockValues.get(key) ?? null);
  target.set.mockReset().mockImplementation(async (key, value) => { mockValues.set(key, value); });
  target.remove.mockReset().mockImplementation(async (key) => { mockValues.delete(key); });
}

beforeEach(() => {
  mockValues.clear();
  mockServer.url = 'http://10.0.2.2:8001/api/v1';
  useMemoryStore(store);
  request.mockReset().mockImplementation(confirmed);
  transitionIdentity({ userId: 1, companyId: 2 });
});

afterEach(() => jest.restoreAllMocks());

/** Controls the device clock and the monotonic clock separately, as a user changing the time would. */
function deviceClocks(wallFrom?: () => number) {
  const start = Date.now();
  let passed = 0;
  let shift = 0;
  if (!wallFrom) jest.spyOn(Date, 'now').mockImplementation(() => start + passed + shift);
  jest.spyOn(performance, 'now').mockImplementation(wallFrom ?? (() => passed));
  return {
    advance: (ms: number) => { passed += ms; },
    elapsed: () => passed,
    setWall: (offset: number) => { shift = offset; },
  };
}

async function pending(): Promise<PendingTransfer> {
  const saved = await loadSavedTransfer();
  if (saved.state !== 'pending') throw new Error(`expected a pending transfer, found ${saved.state}`);
  return saved.record;
}

/** Leaves one unconfirmed transfer behind. */
async function loseTransfer(): Promise<PendingTransfer> {
  request.mockRejectedValueOnce({ kind: 'network', status: null });
  await expect(sendNewTransfer(details)).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
  return pending();
}

describe('first send', () => {
  it('saves the exact request before sending it and clears it once confirmed', async () => {
    let savedAtSendTime: PendingTransfer | undefined;
    request.mockImplementationOnce(async (options) => {
      savedAtSendTime = JSON.parse([...mockValues.values()][0]) as PendingTransfer;
      return confirmed(options);
    });
    await sendNewTransfer(details);
    const sent = request.mock.calls[0][0];
    expect(sent).toMatchObject({ method: 'POST', path: '/accounting/payment-account-transfers' });
    expect(sent.body).toEqual({
      amount: '16.00', client_uuid: sent.idempotencyKey, from_payment_account_id: 1, to_payment_account_id: 2, transfer_date: '2026-11-28',
    });
    expect(savedAtSendTime?.body).toEqual(sent.body);
    expect(mockValues.size).toBe(0);
  });

  it.each(['set', 'get'] as const)('sends nothing when secure storage cannot %s', async (operation) => {
    store[operation].mockRejectedValue(new Error('keystore'));
    await expect(sendNewTransfer(details)).rejects.toMatchObject({ code: 'transfer_not_saved' });
    expect(request).not.toHaveBeenCalled();
  });

  it('refuses a new transfer while one is saved', async () => {
    await loseTransfer();
    await expect(sendNewTransfer({ ...details, amount: '17' })).rejects.toMatchObject({ code: 'transfer_pending' });
    expect(request).toHaveBeenCalledTimes(1);
  });

  it('sends nothing and keeps nothing if the identity changes while saving', async () => {
    store.set.mockImplementationOnce(async (key, value) => {
      mockValues.set(key, value);
      transitionIdentity({ userId: 1, companyId: 3 });
    });
    await expect(sendNewTransfer(details)).rejects.toMatchObject({ code: 'identity_changed' });
    expect(request).not.toHaveBeenCalled();
    expect(mockValues.size).toBe(0);
  });

  it('keeps the record if the identity changes while the request is travelling', async () => {
    request.mockImplementationOnce(async () => {
      transitionIdentity({ userId: null, companyId: null });
      throw { kind: 'cancelled', status: null, code: 'identity_changed' };
    });
    await expect(sendNewTransfer(details)).rejects.toMatchObject({ code: 'identity_changed' });
    transitionIdentity({ userId: 1, companyId: 2 });
    await pending();
  });

  it('posts once for a double confirmation', async () => {
    const guard = () => runGuardedMutation({
      scope: 'settlement-transfer', generation: currentIdentity().generation, mounted: () => true,
      publish: jest.fn(), fallback: 'failed', action: () => sendNewTransfer(details),
    });
    await Promise.all([guard(), guard()]);
    expect(request).toHaveBeenCalledTimes(1);
  });
});

describe('after a restart', () => {
  it('restores the transfer from secure storage and resends identical bytes under the same key', async () => {
    await loseTransfer();
    const first = request.mock.calls[0][0];
    let resent: Sent | undefined;
    // Fresh module instances, as in a new process. Only the stored values carry over.
    jest.resetModules();
    /* eslint-disable @typescript-eslint/no-require-imports -- only require() loads a module again here. */
    const boundary = require('@/session/identityBoundary') as typeof import('@/session/identityBoundary');
    const runtime = require('@/api/runtime') as typeof import('@/api/runtime');
    const secure = require('@/security/secureStore') as typeof import('@/security/secureStore');
    const fresh = require('@/features/accounting/pendingTransfer') as typeof import('@/features/accounting/pendingTransfer');
    /* eslint-enable @typescript-eslint/no-require-imports */
    // The restarted process must not share anything in memory with the one that lost the response.
    expect(runtime.api.request).not.toBe(request);
    expect(fresh.resendSavedTransfer).not.toBe(resendSavedTransfer);
    useMemoryStore(jest.mocked(secure.secureStore));
    jest.mocked(runtime.api.request).mockImplementation(async (options) => {
      resent = options;
      return confirmed(options) as never;
    });
    boundary.transitionIdentity({ userId: 1, companyId: 2 });
    const saved = await fresh.loadSavedTransfer();
    if (saved.state !== 'pending') throw new Error('not restored');
    await fresh.resendSavedTransfer(saved.record);
    expect(JSON.stringify(resent?.body)).toBe(JSON.stringify(first.body));
    expect(resent?.idempotencyKey).toBe(first.idempotencyKey);
    expect(mockValues.size).toBe(0);
  });

  it('has no age limit on resending', async () => {
    const record = await loseTransfer();
    jest.spyOn(Date, 'now').mockReturnValue(record.lastSentAt + 30 * 86400000);
    await resendSavedTransfer(record);
    expect(request.mock.calls[1][0].idempotencyKey).toBe(record.body.client_uuid);
  });

  it('records the new send time before resending', async () => {
    const record = await loseTransfer();
    const later = record.lastSentAt + 5000;
    jest.spyOn(Date, 'now').mockReturnValue(later);
    request.mockImplementationOnce(async () => {
      expect((JSON.parse([...mockValues.values()][0]) as PendingTransfer).lastSentAt).toBe(later);
      throw { kind: 'timeout', status: null };
    });
    await expect(resendSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    expect((await pending()).createdAt).toBe(record.createdAt);
  });

  it('does not resend when the send time cannot be saved', async () => {
    const record = await loseTransfer();
    store.set.mockRejectedValueOnce(new Error('keystore'));
    await expect(resendSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_not_saved' });
    expect(request).toHaveBeenCalledTimes(1);
  });

  it('keeps a confirmed record that cannot be removed, until a status check clears it', async () => {
    store.remove.mockRejectedValueOnce(new Error('keystore'));
    await sendNewTransfer(details);
    await expect(checkSavedTransfer(await pending())).resolves.toBe('posted');
    expect(mockValues.size).toBe(0);
  });
});

describe('status check', () => {
  it('clears the record when the server has the transfer', async () => {
    const record = await loseTransfer();
    await expect(checkSavedTransfer(record)).resolves.toBe('posted');
    expect(request.mock.calls[1][0]).toEqual({ method: 'GET', path: `/accounting/payment-account-transfers/${record.body.client_uuid}` });
    expect(mockValues.size).toBe(0);
  });

  it("accepts only the server's own not-found answer", async () => {
    const record = await loseTransfer();
    request.mockRejectedValueOnce({ kind: 'not_found', status: 404, code: 'transfer_not_found' });
    await expect(checkSavedTransfer(record)).resolves.toBe('not_found');
    await pending();
  });

  it.each([
    { kind: 'not_found', status: 404, code: 'not_found' }, { kind: 'forbidden', status: 403, code: 'forbidden' },
    { kind: 'network', status: null, code: 'network' },
  ])('learns nothing from %o', async (failure) => {
    const record = await loseTransfer();
    request.mockRejectedValueOnce(failure);
    await expect(checkSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_check_failed' });
    await pending();
  });

  it('clears the record when the server reports the transfer as cancelled', async () => {
    const record = await loseTransfer();
    request.mockRejectedValueOnce(cancelledError);
    await expect(checkSavedTransfer(record)).resolves.toBe('cancelled');
    expect(mockValues.size).toBe(0);
  });

});

describe('discard', () => {
  const answer = (data: Record<string, unknown>) => ({ data, meta: null, requestId: null });

  it('asks the server to cancel the key, at once and whatever the device clock says', async () => {
    const record = await loseTransfer();
    jest.spyOn(Date, 'now').mockReturnValue(0);
    request.mockResolvedValueOnce(answer({ state: 'cancelled', client_uuid: record.body.client_uuid.toUpperCase() }));
    await expect(discardSavedTransfer(record)).resolves.toBe('cancelled');
    expect(request.mock.calls[1][0]).toEqual({ method: 'POST', path: `/accounting/payment-account-transfers/${record.body.client_uuid}/cancel` });
    expect(mockValues.size).toBe(0);
  });

  it('keeps the record until the server has answered', async () => {
    const record = await loseTransfer();
    request.mockImplementationOnce(async () => {
      expect(mockValues.size).toBe(1);
      return answer({ state: 'cancelled', client_uuid: record.body.client_uuid });
    });
    await discardSavedTransfer(record);
    expect(request).toHaveBeenCalledTimes(2);
  });

  it('reports a transfer that had already posted', async () => {
    const record = await loseTransfer();
    const uuid = record.body.client_uuid;
    request.mockResolvedValueOnce(answer({ state: 'posted', client_uuid: uuid, transfer: transferFor(record.body) }));
    await expect(discardSavedTransfer(record)).resolves.toBe('posted');
    expect(mockValues.size).toBe(0);
  });

  it('keeps the record if the posted transfer has different terms', async () => {
    const record = await loseTransfer();
    const transfer = transferFor(record.body, { amount: '99.00' });
    request.mockResolvedValueOnce(answer({ state: 'posted', client_uuid: record.body.client_uuid, transfer }));
    await expect(discardSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_discard_failed' });
    await pending();
  });

  it.each([
    {}, { message: '<html>' }, { state: 'cancelled' }, { state: 'cancelled', client_uuid: '00000000-0000-4000-8000-000000000000' },
    { state: 'posted' }, { state: 'posted', transfer: { client_uuid: '00000000-0000-4000-8000-000000000000' } },
  ])('keeps the record when the answer does not confirm this key (%o)', async (data) => {
    const record = await loseTransfer();
    request.mockResolvedValueOnce(answer(data));
    await expect(discardSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_discard_failed' });
    await pending();
  });

  it.each([
    { kind: 'not_found', status: 404, code: 'not_found' }, { kind: 'forbidden', status: 403, code: 'forbidden' },
    { kind: 'server', status: 500, code: 'server' }, { kind: 'network', status: null, code: 'network' },
    { kind: 'timeout', status: null, code: 'timeout' }, { kind: 'conflict', status: 409, code: 'transfer_cancelled' },
  ])('keeps the record when the cancel request fails, as against a server without it (%o)', async (failure) => {
    const record = await loseTransfer();
    request.mockRejectedValueOnce(failure);
    await expect(discardSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_discard_failed' });
    expect((await pending()).body).toEqual(record.body);
  });

  it('keeps the record if the identity changes while cancelling', async () => {
    const record = await loseTransfer();
    request.mockImplementationOnce(async () => {
      transitionIdentity({ userId: null, companyId: null });
      throw { kind: 'cancelled', status: null, code: 'identity_changed' };
    });
    await expect(discardSavedTransfer(record)).rejects.toMatchObject({ code: 'identity_changed' });
    transitionIdentity({ userId: 1, companyId: 2 });
    await pending();
  });

  it('resolves a cancelled record that could not be removed at the next status check', async () => {
    const record = await loseTransfer();
    store.remove.mockRejectedValueOnce(new Error('keystore'));
    request.mockResolvedValueOnce(answer({ state: 'cancelled', client_uuid: record.body.client_uuid }));
    await expect(discardSavedTransfer(record)).resolves.toBe('cancelled');
    request.mockRejectedValueOnce(cancelledError);
    await expect(checkSavedTransfer(await pending())).resolves.toBe('cancelled');
    expect(mockValues.size).toBe(0);
  });

  it('does not act on a record that has since been resolved', async () => {
    const record = await loseTransfer();
    await checkSavedTransfer(record);
    await expect(resendSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_changed' });
    expect(request).toHaveBeenCalledTimes(2);
  });
});

describe('ownership and storage', () => {
  it.each([
    ['another user', () => transitionIdentity({ userId: 9, companyId: 2 })],
    ['another company', () => transitionIdentity({ userId: 1, companyId: 9 })],
    ['another server', () => { mockServer.url = 'https://api.example.test/api/v1'; }],
  ])('hides the record from %s and returns it to its owner', async (_name, change) => {
    const record = await loseTransfer();
    transitionIdentity({ userId: null, companyId: null });
    transitionIdentity({ userId: 1, companyId: 2 });
    change();
    await expect(loadSavedTransfer()).resolves.toEqual({ state: 'none' });
    await expect(resendSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_changed' });
    mockServer.url = 'http://10.0.2.2:8001/api/v1';
    transitionIdentity({ userId: 1, companyId: 2 });
    expect(await pending()).toEqual(record);
    expect(request).toHaveBeenCalledTimes(1);
  });

  it('uses a key SecureStore accepts', async () => {
    await loseTransfer();
    expect([...mockValues.keys()][0]).toMatch(/^[A-Za-z0-9._-]+$/);
  });

  it.each(['not json', 'null', '{"version":1}'])('blocks new transfers while the record is unreadable (%s)', async (raw) => {
    await loseTransfer();
    mockValues.set([...mockValues.keys()][0], raw);
    await expect(loadSavedTransfer()).resolves.toEqual({ state: 'unreadable' });
    await expect(sendNewTransfer(details)).rejects.toMatchObject({ code: 'transfer_pending' });
    expect(request).toHaveBeenCalledTimes(1);
    await removeUnreadableTransfer();
    await sendNewTransfer(details);
    expect(request).toHaveBeenCalledTimes(2);
  });

  it('treats a record belonging to someone else as unreadable', async () => {
    const record = await loseTransfer();
    mockValues.set([...mockValues.keys()][0], JSON.stringify({ ...record, userId: 9 }));
    await expect(loadSavedTransfer()).resolves.toEqual({ state: 'unreadable' });
  });

  it('does not remove a readable record through the unreadable path', async () => {
    await loseTransfer();
    await expect(removeUnreadableTransfer()).rejects.toMatchObject({ code: 'transfer_changed' });
    await pending();
  });

  it('tells subscribers when the record is saved and removed', async () => {
    const listener = jest.fn();
    const unsubscribe = subscribeSavedTransfer(listener);
    await sendNewTransfer(details);
    unsubscribe();
    expect(listener).toHaveBeenCalledTimes(2);
  });
});

it.each([
  [{}, null],
  [{ amount: '0.01' }, null],
  [{ fromAccountId: '' }, 'validation.required'],
  [{ toAccountId: '' }, 'validation.required'],
  [{ amount: ' ' }, 'validation.required'],
  [{ date: '' }, 'validation.required'],
  [{ toAccountId: '1' }, 'accounts.transferSame'],
  [{ amount: '0.00' }, 'accounts.transferFormat'],
  [{ amount: '-1' }, 'accounts.transferFormat'],
  [{ amount: '1.001' }, 'accounts.transferFormat'],
  [{ amount: '1000000000000' }, 'accounts.transferFormat'],
  [{ date: '28-11-2026' }, 'accounts.transferFormat'],
  [{ date: '2026-02-30' }, 'accounts.transferFormat'],
])('checks the form before anything is saved (%o)', (change, problem) => {
  expect(transferInputProblem({ ...details, ...change })).toBe(problem);
});

/** Sends a new transfer, or resends a lost one, with `answer` as the server's reply to the POST. */
const attempts = {
  'first send': async (answer: () => Promise<never>) => {
    request.mockImplementationOnce(answer);
    return sendNewTransfer(details);
  },
  resend: async (answer: () => Promise<never>) => {
    const record = await loseTransfer();
    request.mockImplementationOnce(answer);
    return resendSavedTransfer(record);
  },
};
const both = Object.keys(attempts) as (keyof typeof attempts)[];
const rejects = (error: unknown) => () => Promise.reject(error) as Promise<never>;
const posts = () => request.mock.calls.filter(([options]) => options.method === 'POST');

async function sentUuid(): Promise<string> {
  return posts()[0][0].idempotencyKey!;
}

describe.each(both)('what a %s answer proves', (attempt) => {
  const send = (error: unknown) => attempts[attempt](rejects(error));

  it.each([
    ['401', http(401, { message: 'Unauthenticated.' })],
    ['inactive account', apiError(403, 'account_inactive')],
  ])('keeps the transfer on %s and passes the error on for sign-in recovery', async (_name, error) => {
    await expect(send(error)).rejects.toBe(error);
    const uuid = await sentUuid();
    expect((await pending()).body.client_uuid).toBe(uuid);

    // The client ends the session; signing in again offers the same bytes under the same key.
    transitionIdentity({ userId: null, companyId: null });
    transitionIdentity({ userId: 1, companyId: 2 });
    const before = request.mock.calls.length;
    await resendSavedTransfer(await pending());
    expect(request.mock.calls[before][0].idempotencyKey).toBe(uuid);
    expect(new Set(posts().map(([options]) => options.idempotencyKey)).size).toBe(1);
  });

  it('keeps the transfer on 429, makes no request during Retry-After, and never resends by itself', async () => {
    jest.useFakeTimers({ now: 1_000_000 });
    try {
      await expect(send(http(429, { message: 'Too Many Attempts.' }, 90))).rejects.toMatchObject({
        code: 'transfer_unconfirmed', message: expect.stringContaining('90 seconds'),
      });
      const record = await pending();
      expect(record.retryWait).toEqual({ from: 1_000_000, until: 1_090_000 });
      deviceClocks(() => Date.now());
      const calls = request.mock.calls.length;
      await jest.advanceTimersByTimeAsync(89_000);
      for (const action of [resendSavedTransfer, checkSavedTransfer, discardSavedTransfer]) {
        await expect(action(record)).rejects.toMatchObject({ code: 'transfer_wait', message: expect.stringContaining('1 seconds') });
      }
      await jest.advanceTimersByTimeAsync(3_600_000);
      expect(request).toHaveBeenCalledTimes(calls);
      await resendSavedTransfer(await pending());
      expect(request.mock.calls[calls][0].idempotencyKey).toBe(record.body.client_uuid);
    } finally {
      jest.useRealTimers();
    }
  });

  it('keeps a 429 without Retry-After and allows the user to act at once', async () => {
    await expect(send(http(429))).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    const record = await pending();
    expect(record.retryWait).toBeUndefined();
    await expect(checkSavedTransfer(record)).resolves.toBe('posted');
  });

  it.each(['transfer_cancelled', 'idempotency_conflict', 'source_posting_conflict'])(
    'settles a 409 %s only from a read for the same key', async (code) => {
      request.mockClear();
      const answer = code === 'transfer_cancelled' ? 'cancelled' : 'posted';
      const result = attempts[attempt](async () => {
        if (answer === 'cancelled') request.mockRejectedValueOnce(cancelledError);
        throw apiError(409, code);
      });
      await expect(result).resolves.toBe(answer);
      const last = request.mock.calls.at(-1)![0];
      expect(last).toEqual({ method: 'GET', path: `/accounting/payment-account-transfers/${await sentUuid()}` });
      expect(mockValues.size).toBe(0);
    });

  it.each(['transfer_cancelled', 'idempotency_conflict', 'source_posting_conflict'])(
    'keeps the transfer after a 409 %s the read does not confirm', async (code) => {
      for (const unconfirmed of [
        rejects(apiError(404, 'transfer_not_found')),
        rejects(http(404, { message: 'The route could not be found.' })),
        rejects({ kind: 'network', status: null }),
        rejects(apiError(409, 'something_else')),
        async () => reply({}),
        async () => reply({ transfer: null }),
      ]) {
        mockValues.clear();
        await expect(attempts[attempt](async () => {
          request.mockImplementationOnce(unconfirmed);
          throw apiError(409, code);
        })).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
        await pending();
      }
    });

  it.each([
    ['client_uuid', '00000000-0000-4000-8000-000000000000'], ['company_id', 99], ['from_payment_account_id', 2],
    ['to_payment_account_id', 9], ['amount', '16.01'], ['amount', 16], ['transfer_date', '2026-11-27T00:00:00.000000Z'], ['transfer_date', null],
  ])('does not reconcile a conflict with a transfer whose %s differs (%s)', async (field, value) => {
    await expect(attempts[attempt](async () => {
      const uuid = await sentUuid();
      const saved = (await pending()).body;
      request.mockResolvedValueOnce(reply({ transfer: transferFor(saved, { client_uuid: uuid, [field]: value }) }));
      throw apiError(409, 'idempotency_conflict');
    })).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    await pending();
  });

  it('passes on a sign-in failure met while reconciling, and keeps the transfer', async () => {
    const expired = http(401, { message: 'Unauthenticated.' });
    await expect(attempts[attempt](async () => {
      request.mockRejectedValueOnce(expired);
      throw apiError(409, 'idempotency_conflict');
    })).rejects.toBe(expired);
    await pending();
  });

  it.each([
    ['no code', http(409)], ['an unknown code', apiError(409, 'duplicate_request')],
    ['another resource', apiError(409, 'subscription_conflict')], ['an HTML body', http(409, { message: '<html>' })],
  ])('keeps the transfer on a 409 with %s, without another request', async (_name, error) => {
    request.mockClear();
    await expect(send(error)).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    await pending();
    expect(request.mock.calls.at(-1)![0].method).toBe('POST');
  });

  it.each([
    ['400', http(400)], ['403', apiError(403, 'forbidden')], ['tenant context', apiError(403, 'tenant_context_required')],
    ['404 account', http(404, { message: 'No query results.' })], ['account not found', apiError(404, 'account_not_found')],
    ['405', http(405)], ['408', http(408)], ['413', http(413)], ['419', http(419)],
    ['locked period', apiError(422, 'period_locked')], ['period overlap', apiError(422, 'period_overlap')],
    ['accounting date', apiError(422, 'invalid_accounting_date')], ['account not postable', apiError(422, 'account_not_postable')],
    ['foreign dimension', apiError(422, 'cross_company_dimension')], ['unknown 422', apiError(422, 'something_new')],
    ['422 without field errors', http(422, { message: 'Invalid.' })],
    ['422 for an unknown field', http(422, { message: 'Invalid.', errors: { branch_id: ['Required.'] } })],
    ['422 with one unknown field', http(422, { errors: { amount: ['Bad.'], branch_id: ['Required.'] } })],
    ['422 HTML', http(422, { message: '<html>' })],
    ['500', http(500)], ['502', http(502, { message: '<html>' })], ['503', http(503, {}, 5)],
    ['network', { kind: 'network', status: null }], ['timeout', { kind: 'timeout', status: null }],
    ['a thrown string', 'boom'], ['nothing', undefined],
  ])('keeps the transfer on %s', async (_name, error) => {
    await expect(send(error)).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    await pending();
  });

  it.each([
    ['nothing', undefined], ['an empty object', {}], ['HTML', { message: '<html>' }], ['a list', []], ['a string', 'ok'],
    ['a null transfer', { transfer: null }], ['a text transfer', { transfer: 'posted' }], ['only a UUID', { transfer: { client_uuid: 'x' } }],
    ['a success flag', { success: true }],
  ])('keeps the transfer when a success status carries %s', async (_name, data) => {
    await expect(attempts[attempt](async () => reply(data))).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    await pending();
  });

  it.each([['16', '16.00'], ['016.5', '16.50'], ['16.50', '16.50']])('matches the amount %s returned as %s', async (typed, returned) => {
    const answer = async () => reply({ transfer: transferFor((await pending()).body, { amount: returned }) });
    if (attempt === 'first send') {
      request.mockImplementationOnce(answer);
      await expect(sendNewTransfer({ ...details, amount: typed })).resolves.toBe('posted');
    } else {
      request.mockRejectedValueOnce({ kind: 'network', status: null });
      await expect(sendNewTransfer({ ...details, amount: typed })).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
      request.mockImplementationOnce(answer);
      await expect(resendSavedTransfer(await pending())).resolves.toBe('posted');
    }
  });
});

describe('rejections decided by the request itself', () => {
  const contentRejections: [string, ClassifiedError][] = [
    ['same account', apiError(422, 'same_payment_account')],
    ['zero amount', apiError(422, 'invalid_transfer_amount')],
    ...['client_uuid', 'from_payment_account_id', 'to_payment_account_id', 'transfer_date', 'amount'].map(
      (field): [string, ClassifiedError] => [field, http(422, { message: 'Invalid.', errors: { [field]: ['Invalid.'] } })],
    ),
  ];

  it.each(contentRejections)('removes a first attempt rejected for %s', async (_name, error) => {
    await expect(attempts['first send'](rejects(error))).rejects.toBe(error);
    expect(mockValues.size).toBe(0);
  });

  it.each(contentRejections)('keeps a resend rejected for %s, for the user to discard', async (_name, error) => {
    await expect(attempts.resend(rejects(error))).rejects.toMatchObject({ code: 'transfer_unconfirmed' });
    await pending();
  });
});

describe('Retry-After', () => {
  const wait = (seconds: number) => loseTransfer().then(async (record) => {
    request.mockRejectedValueOnce(http(429, {}, seconds));
    await expect(checkSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_check_failed' });
    return pending();
  });

  it.each([checkSavedTransfer, discardSavedTransfer])('is remembered from a status check or a discard', async (action) => {
    const record = await loseTransfer();
    request.mockRejectedValueOnce(http(429, {}, 30));
    await expect(action(record)).rejects.toMatchObject({ message: expect.stringContaining('30 seconds') });
    await expect(resendSavedTransfer(await pending())).rejects.toMatchObject({ code: 'transfer_wait' });
    expect(request).toHaveBeenCalledTimes(2);
  });

  it('still applies to a fresh read of the saved transfer', async () => {
    await wait(60);
    await expect(resendSavedTransfer(await pending())).rejects.toMatchObject({ code: 'transfer_wait' });
  });

  it.each([[3_601], [7_200], [999_999]])('is honoured in full when it is %s seconds', async (seconds) => {
    const clock = deviceClocks();
    const record = await wait(seconds);
    const { from, until } = record.retryWait!;
    expect(until - from).toBe(seconds * 1000);
    const calls = request.mock.calls.length;
    for (const elapsed of [3_600_000, seconds * 1000 - 1000]) {
      clock.advance(elapsed - clock.elapsed());
      for (const action of [resendSavedTransfer, checkSavedTransfer, discardSavedTransfer]) {
        await expect(action(await pending())).rejects.toMatchObject({ code: 'transfer_wait' });
      }
    }
    expect(request).toHaveBeenCalledTimes(calls);
    clock.advance(1000);
    await expect(checkSavedTransfer(await pending())).resolves.toBe('posted');
  });

  it('is not shortened by setting the device clock forward while the app runs', async () => {
    const clock = deviceClocks();
    await wait(7_200);
    clock.setWall(30 * 86_400_000);
    await expect(resendSavedTransfer(await pending())).rejects.toMatchObject({
      code: 'transfer_wait', message: expect.stringContaining('7200 seconds'),
    });
  });

  it('is not shortened by setting the device clock back while the app runs', async () => {
    const clock = deviceClocks();
    await wait(60);
    clock.setWall(-86_400_000);
    await expect(checkSavedTransfer(await pending())).rejects.toMatchObject({ code: 'transfer_wait' });
    expect(request).toHaveBeenCalledTimes(2);
    clock.advance(60_000);
    await expect(checkSavedTransfer(await pending())).resolves.toBe('posted');
  });

  // A restart is a saved wait with nothing in memory for its UUID.
  const afterRestart = async (retryWait: { from: number; until: number }) => {
    const record = await loseTransfer();
    mockValues.set([...mockValues.keys()][0], JSON.stringify({ ...record, retryWait }));
    return pending();
  };

  it('still applies after a restart', async () => {
    const clock = deviceClocks();
    const now = Date.now();
    const record = await afterRestart({ from: now, until: now + 7_200_000 });
    clock.advance(7_199_000);
    await expect(resendSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_wait' });
    clock.advance(1000);
    await expect(resendSavedTransfer(await pending())).resolves.toBe('posted');
  });

  it('starts again in full, once, when the clock was set back before a restart', async () => {
    const clock = deviceClocks();
    const now = Date.now();
    // Received while the clock was a day ahead of where it is now.
    const record = await afterRestart({ from: now + 86_400_000, until: now + 86_490_000 });
    const calls = request.mock.calls.length;
    await expect(checkSavedTransfer(record)).rejects.toMatchObject({
      code: 'transfer_wait', message: expect.stringContaining('90 seconds'),
    });
    expect((await pending()).retryWait).toEqual({ from: now, until: now + 90_000 });
    clock.advance(89_000);
    await expect(checkSavedTransfer(await pending())).rejects.toMatchObject({ message: expect.stringContaining('1 seconds') });
    expect(request).toHaveBeenCalledTimes(calls);
    clock.advance(1000);
    await expect(checkSavedTransfer(await pending())).resolves.toBe('posted');
  });

  it('applies while the app runs even if it cannot be saved', async () => {
    deviceClocks();
    const record = await loseTransfer();
    request.mockRejectedValueOnce(http(429, {}, 120));
    store.set.mockRejectedValueOnce(new Error('storage unavailable'));
    await expect(checkSavedTransfer(record)).rejects.toMatchObject({ code: 'transfer_check_failed' });
    expect((await pending()).retryWait).toBeUndefined();
    await expect(resendSavedTransfer(await pending())).rejects.toMatchObject({ code: 'transfer_wait' });
    expect(request).toHaveBeenCalledTimes(2);
  });

  it.each([['soon'], [{ from: 1 }], [{ from: 'a', until: 2 }], [null]])('treats a saved wait of %j as unreadable', async (retryWait) => {
    const record = await loseTransfer();
    mockValues.set([...mockValues.keys()][0], JSON.stringify({ ...record, retryWait }));
    await expect(loadSavedTransfer()).resolves.toEqual({ state: 'unreadable' });
  });

  it.each([
    ['120', 120], [' 5 ', 5], ['Thu, 01 Jan 1970 00:01:30 GMT', 80], ['0', undefined], ['-5', undefined], ['1.5', undefined],
    ['soon', undefined], ['2026-11-28', undefined], ['', undefined], [null, undefined], ['Thu, 01 Jan 1970 00:00:01 GMT', undefined],
    ['86400', 86_400], ['30, 120', 120], ['120,0', 120], ['0, 0', undefined], ['9'.repeat(400), 1e12],
  ])('reads the header %j as %s seconds', (header, seconds) => {
    expect(parseRetryAfter(header, null, 10_000)).toBe(seconds);
  });

  it.each([
    ['a device clock far ahead', 'Thu, 01 Jan 1970 00:00:00 GMT', 99_000_000, 90],
    ['a device clock far behind', 'Thu, 01 Jan 1970 00:00:30 GMT', 0, 60],
    ['an unreadable server date', 'yesterday', 10_000, 80],
  ])('measures an HTTP date from the server date, with %s', (_name, serverDate, now, seconds) => {
    expect(parseRetryAfter('Thu, 01 Jan 1970 00:01:30 GMT', serverDate, now)).toBe(seconds);
  });

  it.each([429, 503])('keeps the wait of a %s whose body cannot be read', async (status) => {
    transitionIdentity({ userId: null, companyId: null });
    const fetchImpl = jest.fn(async () => ({
      ok: false, status, headers: new Headers({ 'retry-after': '7200' }),
      text: async () => { throw new Error('connection closed'); },
    })) as unknown as typeof fetch;
    const client = createApiClient({ baseUrl: 'http://api.test', getToken: async () => null, getCompanyId: () => null, fetchImpl });
    await expect(client.request({ method: 'GET', path: '/x' })).rejects.toMatchObject({ status, retryAfterSeconds: 7200 });
  });

  it.each([[429, '45', 45], [503, '45', 45], [429, null, undefined], [409, '45', undefined]])(
    'is taken by the API client from a %s response with header %j', async (status, header, seconds) => {
      transitionIdentity({ userId: null, companyId: null });
      const fetchImpl = jest.fn(async () => ({
        ok: false, status, headers: new Headers(header ? { 'retry-after': header } : {}), text: async () => '{}',
      })) as unknown as typeof fetch;
      const client = createApiClient({ baseUrl: 'http://api.test', getToken: async () => null, getCompanyId: () => null, fetchImpl });
      const error = await client.request({ method: 'GET', path: '/x' }).catch((reason: ClassifiedError) => reason);
      expect((error as ClassifiedError).retryAfterSeconds).toBe(seconds);
      expect(fetchImpl).toHaveBeenCalledTimes(1);
    });
});

describe('sign-in failures on status check and discard', () => {
  it.each([checkSavedTransfer, discardSavedTransfer])('keeps the transfer and passes the error on', async (action) => {
    const record = await loseTransfer();
    const expired = http(401, { message: 'Unauthenticated.' });
    request.mockRejectedValueOnce(expired);
    await expect(action(record)).rejects.toBe(expired);
    await pending();
  });
});
