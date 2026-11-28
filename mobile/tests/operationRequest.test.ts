import { createOperationRequest } from '@/api/operationRequest';
import { api } from '@/api/runtime';
import { transitionIdentity } from '@/session/identityBoundary';

jest.mock('@/api/runtime', () => ({ api: { request: jest.fn() } }));
const request = jest.mocked(api.request);
const trip = { method: 'POST', path: '/trips', body: { freight_amount: '12' } } as const;

beforeEach(() => {
  request.mockReset().mockResolvedValue({ data: {}, meta: null, requestId: null });
  transitionIdentity({ userId: 1, companyId: 2 });
});

it('reuses the exact request after a lost acknowledgement and separates a subsequent new trip', async () => {
  const submit = createOperationRequest();
  request.mockRejectedValueOnce({ status: null });
  await expect(submit(trip)).rejects.toMatchObject({ status: null });
  expect(request).toHaveBeenCalledTimes(1);
  await expect(submit({ ...trip, body: { freight_amount: '14' } })).rejects.toMatchObject({ code: 'verify_previous_submission' });
  await submit(trip);
  expect(request.mock.calls[1]).toEqual(request.mock.calls[0]);
  await expect(submit(trip)).rejects.toMatchObject({ code: 'verify_previous_submission' });
  await createOperationRequest()(trip);
  expect(request.mock.calls[2][0].idempotencyKey).not.toEqual(request.mock.calls[0][0].idempotencyKey);
});

it.each([{ path: '/diesel-entries', body: trip.body }, { path: trip.path, body: { freight_amount: '17' } }])(
  'rotates the key for a corrected submission after validation', async (change) => {
    const submit = createOperationRequest();
    request.mockRejectedValueOnce({ status: 422 });
    await expect(submit(trip)).rejects.toMatchObject({ status: 422 });
    await submit({ ...trip, ...change });
    const keys = request.mock.calls.map(([options]) => options.idempotencyKey);
    expect(keys[0]).toMatch(/^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/i);
    expect(keys[1]).not.toEqual(keys[0]);
  },
);

it.each([{ userId: 2, companyId: 2 }, { userId: 1, companyId: 3 }])('rejects stale intents across identity transitions', async (identity) => {
  const submit = createOperationRequest();
  const pending = submit(trip);
  transitionIdentity(identity);
  await expect(pending).rejects.toMatchObject({ code: 'identity_changed' });
  await expect(submit(trip)).rejects.toMatchObject({ code: 'identity_changed' });
  await createOperationRequest()(trip);
  expect(request.mock.calls[1][0].idempotencyKey).not.toBe(request.mock.calls[0][0].idempotencyKey);
});

it('blocks concurrent requests and ambiguous re-entry on accounting routes without response replay', async () => {
  const submit = createOperationRequest();
  const receipt = { ...trip, path: '/accounting/party-receipts' };
  request.mockRejectedValueOnce({ status: 503 });
  const pending = submit(receipt);
  await expect(submit(receipt)).rejects.toMatchObject({ code: 'verify_previous_submission' });
  await expect(pending).rejects.toMatchObject({ status: 503 });
  await expect(submit(receipt)).rejects.toMatchObject({ code: 'verify_previous_submission' });
  expect(request).toHaveBeenCalledTimes(1);
});

it('preserves wire bytes across reordered fields and refuses an uncertain replay after seven days', async () => {
  const submit = createOperationRequest();
  const now = jest.spyOn(Date, 'now').mockReturnValue(100);
  try {
    request.mockRejectedValue({ status: null });
    await expect(submit({ ...trip, body: { notes: 'test', freight_amount: '12' } })).rejects.toMatchObject({ status: null });
    const reordered = { ...trip, body: { freight_amount: '12', notes: 'test' } };
    await expect(submit(reordered)).rejects.toMatchObject({ status: null });
    expect(JSON.stringify(request.mock.calls[1])).toBe(JSON.stringify(request.mock.calls[0]));
    now.mockReturnValue(100 + 7 * 86400000);
    await expect(submit(reordered)).rejects.toMatchObject({ code: 'verify_previous_submission' });
    expect(request).toHaveBeenCalledTimes(2);
  } finally {
    now.mockRestore();
  }
});
