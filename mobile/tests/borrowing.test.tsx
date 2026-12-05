/// <reference types="jest" />
/** Loan and Cash Credit money entries with a replaced network and secure storage. Not a device test. */
import '@/i18n';

import { discardSubmission, loadSubmission, resendSubmission, sendSubmission } from '@/features/shared/savedSubmission';
import { transitionIdentity } from '@/session/identityBoundary';

const mockFetch = jest.fn();
const mockValues = new Map<string, string>();

jest.mock('@/security/secureStore', () => ({ secureStore: {
  get: async (key: string) => mockValues.get(key) ?? null,
  set: async (key: string, value: string) => { mockValues.set(key, value); },
  remove: async (key: string) => { mockValues.delete(key); },
} }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/api/runtime', () => {
  const { createApiClient } = jest.requireActual<typeof import('@/api/client')>('@/api/client');
  return { api: createApiClient({ baseUrl: 'http://api.test', getToken: async () => 'test-token', getCompanyId: () => '2', fetchImpl: (...args: unknown[]) => mockFetch(...args) }) };
});
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

const sent: { path: string; body: string | undefined }[] = [];
let answer: 'lost' | 'ok' | 'refused' | 'pending' = 'ok';
const reply = (status: number, body: unknown) => ({ ok: status < 400, status, headers: new Headers(), text: async () => JSON.stringify(body) });

beforeEach(() => {
  sent.length = 0;
  mockValues.clear();
  answer = 'ok';
  mockFetch.mockReset().mockImplementation(async (url: string, init: { body?: string }) => {
    const path = url.replace('http://api.test', '');
    sent.push({ path, body: init.body });
    if (path.startsWith('/submissions/')) return reply(200, { success: true, data: { state: 'cancelled' } });
    if (answer === 'lost') throw new TypeError('Network request failed');
    if (answer === 'ok') return reply(201, { success: true, data: {} });
    const code = answer === 'pending' ? 'loan_breakdown_pending' : 'loan_principal_exceeds';
    return reply(422, { success: false, error: { code, message: code } });
  });
  transitionIdentity({ userId: 7, companyId: 2 });
});

const entry = { path: '/accounting/vehicle-loans/1/payments', body: { amount: '100.00' }, title: 'Pay EMI', summary: 'Amount: 100' };

it('keeps an unanswered entry across a restart, blocks a second one and resends the same bytes', async () => {
  answer = 'lost';
  await expect(sendSubmission('loan.1', entry)).rejects.toMatchObject({ code: 'submission_unconfirmed' });
  await expect(sendSubmission('loan.1', entry)).rejects.toMatchObject({ code: 'submission_pending' });
  transitionIdentity({ userId: null, companyId: null });
  transitionIdentity({ userId: 7, companyId: 2 });
  answer = 'ok';
  await resendSubmission('loan.1');
  expect(sent).toHaveLength(2);
  expect(sent[1]).toEqual(sent[0]);
  expect(await loadSubmission('loan.1')).toBeNull();
});

it('removes a discarded entry only after the server settles its key', async () => {
  answer = 'lost';
  await expect(sendSubmission('loan.1', entry)).rejects.toBeTruthy();
  const key = (await loadSubmission('loan.1'))!.key;
  await expect(discardSubmission('loan.1')).resolves.toBe('cancelled');
  expect(sent.at(-1)!.path).toBe(`/submissions/${key}/cancel`);
  expect(mockValues.size).toBe(0);
});

it('forgets a refused entry and treats a pending EMI as recorded', async () => {
  answer = 'refused';
  await expect(sendSubmission('loan.1', entry)).rejects.toMatchObject({ code: 'loan_principal_exceeds' });
  expect(mockValues.size).toBe(0);
  answer = 'pending';
  await expect(sendSubmission('loan.1', entry)).resolves.toBeUndefined();
  expect(mockValues.size).toBe(0);
});
