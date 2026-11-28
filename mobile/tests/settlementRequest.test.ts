import { api } from '@/api/runtime';
import { createOperationRequest } from '@/api/operationRequest';
import { postSettlement } from '@/features/accounting/settlementRequest';
import { currentIdentity, transitionIdentity } from '@/session/identityBoundary';
import { runGuardedMutation } from '@/session/mutationGuard';

jest.mock('@/api/runtime', () => ({ api: { request: jest.fn() } }));
const request = jest.mocked(api.request);
const fields = { amount: '31.00', allocationAmount: '7.00', allocationId: '8', partyId: '3', pumpId: '4', paymentAccountId: '5', toAccountId: '6', date: '2026-11-28' };
beforeEach(() => {
  request.mockReset().mockResolvedValue({ data: {}, meta: null, requestId: null });
  transitionIdentity({ userId: 1, companyId: 2 });
});

it.each(['receipt', 'payment', 'transfer'] as const)('guards double confirmation and blocks ambiguous %s after remount', async (kind) => {
  const submit = createOperationRequest();
  const input = { ...fields, kind };
  request.mockRejectedValueOnce({ kind: 'timeout', status: null });
  const guard = () => runGuardedMutation({
    scope: 'settlement-' + kind, generation: currentIdentity().generation, mounted: () => true,
    publish: jest.fn(), fallback: 'failed', action: () => postSettlement(submit, input),
  });
  await Promise.all([guard(), guard()]);
  await expect(postSettlement(createOperationRequest(), { ...input, amount: '32' })).rejects.toMatchObject({ code: 'verify_previous_submission' });
  expect(request).toHaveBeenCalledTimes(1);
  const { body } = request.mock.calls[0][0];
  if (kind === 'transfer') expect(body).not.toHaveProperty('allocations');
  else expect(body).toHaveProperty('allocations', [{ [kind === 'receipt' ? 'receivable_id' : 'payable_id']: 8, amount: '7.00' }]);
});

it.each(['receipt', 'payment', 'transfer'] as const)('permits corrected validation and a new confirmed %s', async (kind) => {
  const submit = createOperationRequest();
  const input = { ...fields, kind };
  request.mockRejectedValueOnce({ kind: 'validation', status: 422 });
  await expect(postSettlement(submit, input)).rejects.toMatchObject({ status: 422 });
  const corrected = { ...input, amount: '33' };
  await postSettlement(submit, corrected);
  await postSettlement(createOperationRequest(), corrected);
  expect(new Set(request.mock.calls.map(([options]) => options.idempotencyKey)).size).toBe(3);
});
