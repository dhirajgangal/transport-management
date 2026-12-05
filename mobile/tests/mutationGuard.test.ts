/// <reference types="jest" />
import { getDocumentAsync, type DocumentPickerResult } from 'expo-document-picker';

import { api } from '@/api/runtime';
import {
  accrueCompensation,
  compensationAccrualScope,
  importFastagStatement,
  statementImportScope,
} from '@/features/accounting/guardedActions';
import { currentIdentity, pauseProtectedWork, resetIdentityBoundaryForTests, transitionIdentity } from '@/session/identityBoundary';
import { runGuardedMutation } from '@/session/mutationGuard';

jest.mock('@/api/runtime', () => ({ api: { request: jest.fn() } }));
jest.mock('expo-file-system', () => ({ File: class { async bytes() { return new Uint8Array([65]); } } }));
jest.mock('expo-document-picker', () => ({ getDocumentAsync: jest.fn() }));

const request = jest.mocked(api.request);
const pick = jest.mocked(getDocumentAsync);

function deferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((done) => { resolve = done; });
  return { promise, resolve };
}

function attempt(scope: string) {
  return {
    scope,
    generation: currentIdentity().generation,
    mounted: () => true,
    publish: jest.fn(),
    onSuccess: jest.fn(),
    fallback: 'Unable to complete request',
  };
}

const selected: DocumentPickerResult = {
  canceled: false,
  assets: [{ uri: 'file:///statement.csv', name: 'statement.csv', mimeType: 'text/csv', lastModified: 0 }],
};

beforeEach(() => {
  jest.resetAllMocks();
  transitionIdentity({ userId: 1, companyId: 2 });
  request.mockResolvedValue({ data: { statement_import: { id: 5 } } } as never);
});

afterEach(resetIdentityBoundaryForTests);

const upload = (assertCurrent: () => void) => importFastagStatement(assertCurrent, '7');

it('sends one production request for two immediate submissions', async () => {
  const action = () => accrueCompensation('23');
  const state = attempt(compensationAccrualScope);
  const pending = deferred<never>();
  request.mockReturnValueOnce(pending.promise);
  const first = runGuardedMutation({ ...state, action });
  await runGuardedMutation({ ...attempt(compensationAccrualScope), action });
  expect(request).toHaveBeenCalledTimes(1);
  expect(request).toHaveBeenCalledWith(expect.objectContaining({ method: 'POST', path: '/accounting/driver-compensation-entries/23/accrue' }));
  pending.resolve({ data: {} } as never);
  await first;
  expect(state.publish.mock.calls).toEqual([[{ submitting: true, error: null }], [{ submitting: false, error: null }]]);
});

it('opens one picker and uploads one multipart statement for duplicate taps', async () => {
  const state = attempt(statementImportScope);
  pick.mockResolvedValueOnce(selected);
  const first = runGuardedMutation({ ...state, action: upload });
  await runGuardedMutation({ ...state, action: upload });
  await first;
  expect(pick).toHaveBeenCalledTimes(1);
  expect(request).toHaveBeenCalledTimes(1);
  expect(request).toHaveBeenCalledWith(expect.objectContaining({ method: 'POST', path: '/accounting/fastag/statement-imports', formData: expect.any(FormData) }));
  expect(state.onSuccess).toHaveBeenCalledWith(5);
});

it('aborts a deferred upload when the company changes while the picker is open', async () => {
  const state = attempt(statementImportScope);
  const pending = deferred<DocumentPickerResult>();
  pick.mockReturnValueOnce(pending.promise);
  const first = runGuardedMutation({ ...state, action: upload });
  await Promise.resolve();
  expect(pick).toHaveBeenCalled();
  transitionIdentity({ userId: 1, companyId: 3 });
  pending.resolve(selected);
  await first;
  expect(request).not.toHaveBeenCalled();
  expect(state.onSuccess).not.toHaveBeenCalled();
  expect(state.publish).toHaveBeenCalledTimes(1);
});

it('suppresses a completed accrual callback while protected work is paused for logout', async () => {
  const state = attempt(compensationAccrualScope);
  const pending = deferred<never>();
  request.mockReturnValueOnce(pending.promise);
  const first = runGuardedMutation({ ...state, action: () => accrueCompensation('23') });
  pauseProtectedWork();
  pending.resolve({ data: {} } as never);
  await first;
  expect(state.onSuccess).not.toHaveBeenCalled();
  expect(state.publish).toHaveBeenLastCalledWith({ submitting: false, error: null });
});

it('releases the import lock after a picker error or cancellation', async () => {
  const state = attempt(statementImportScope);
  pick.mockRejectedValueOnce(new Error('Picker failed'));
  await runGuardedMutation({ ...state, action: upload });
  expect(state.publish).toHaveBeenLastCalledWith({ submitting: false, error: 'Unable to complete request' });
  pick.mockResolvedValueOnce({ canceled: true, assets: null });
  await runGuardedMutation({ ...state, action: upload });
  expect(state.onSuccess).toHaveBeenCalledWith(null);
  expect(request).not.toHaveBeenCalled();
});

it('reproduces the URI encoder failure and encodes the production CSV and its stable key on manual retry', async () => {
  // Exercise the encoder installed by the pinned Expo SDK global fetch.
  const { convertFormDataAsync } = jest.requireActual('../node_modules/expo/src/winter/fetch/convertFormData');
  const legacy = { entries: () => [['file', { uri: 'file:///statement.csv', name: 'statement.csv', type: 'text/csv' }]] };
  await expect(convertFormDataAsync(legacy)).rejects.toThrow('Unsupported FormDataPart implementation');
  const { installFormDataPatch } = jest.requireActual('../node_modules/expo/src/winter/FormData');
  const previous = globalThis.FormData;
  globalThis.FormData = installFormDataPatch(jest.requireActual('react-native/Libraries/Network/FormData').default);
  try {
    pick.mockResolvedValue(selected);
    request.mockRejectedValueOnce({ status: null });
    await expect(upload(() => {})).rejects.toMatchObject({ status: null });
    await upload(() => {});
    const encoded = await Promise.all(request.mock.calls.map(async ([{ formData }]) => {
      const result = await convertFormDataAsync(formData, 'test-boundary');
      return String.fromCharCode(...result.body);
    }));
    expect(encoded[0]).toContain('filename="statement.csv"');
    expect(encoded[0]).toContain('\r\nA\r\n');
    expect(encoded[0]).toContain('name="idempotency_key"');
    expect(encoded[0]).toContain('name="fastag_account_id"');
    expect(encoded[1]).toBe(encoded[0]);
  } finally {
    globalThis.FormData = previous;
  }
});
