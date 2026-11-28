import type { createOperationRequest } from '@/api/operationRequest';
import { currentIdentity, isCurrentGeneration, subscribeIdentity } from '@/session/identityBoundary';
import i18n from '@/i18n';
import { allocationDecision } from './contract';

type Settlement = {
  kind: 'receipt' | 'payment' | 'transfer';
  partyId: string; pumpId: string; paymentAccountId: string; toAccountId: string;
  allocationId: string; allocationAmount: string; amount: string; date: string;
};

// A form remount must not turn an unknown outcome into a fresh financial request.
const unresolved = new Set<Settlement['kind']>();
subscribeIdentity(() => unresolved.clear());

export async function postSettlement(submitOperation: ReturnType<typeof createOperationRequest>, input: Settlement) {
  const generation = currentIdentity().generation;
  if (!unresolved.has(input.kind)) {
    try {
      return await sendSettlement(submitOperation, input);
    } catch (error) {
      const failure = error as { kind?: string; status?: number };
      const ambiguous = failure?.status === 408 || ['network', 'timeout', 'server', 'offline', 'cancelled'].includes(failure?.kind ?? '');
      if (!isCurrentGeneration(generation) || !ambiguous) throw error;
      unresolved.add(input.kind);
    }
  }
  throw {
    kind: 'conflict', status: 409, code: 'verify_previous_submission',
    message: i18n.t('accounts.uncertainSettlement'),
  };
}

function sendSettlement(submitOperation: ReturnType<typeof createOperationRequest>, input: Settlement) {
  const { kind, partyId, pumpId, paymentAccountId, toAccountId, allocationId, allocationAmount, amount, date } = input;
  if (kind === 'transfer') {
    return submitOperation({
      method: 'POST',
      path: '/accounting/payment-account-transfers',
      body: {
        from_payment_account_id: Number(paymentAccountId),
        to_payment_account_id: Number(toAccountId),
        transfer_date: date.trim(),
        amount: amount.trim(),
      },
    });
  }
  const decision = allocationDecision(allocationId, allocationAmount);
  if (decision.status === 'incomplete') {
    throw new Error('allocation_incomplete');
  }
  const payload: Record<string, unknown> = kind === 'receipt'
    ? { party_id: Number(partyId), payment_account_id: Number(paymentAccountId), receipt_date: date.trim(), amount: amount.trim() }
    : { fuel_pump_id: Number(pumpId), payment_account_id: Number(paymentAccountId), payment_date: date.trim(), amount: amount.trim() };
  if (decision.status === 'include') {
    payload.allocations = [kind === 'receipt'
      ? { receivable_id: Number(decision.id), amount: decision.amount }
      : { payable_id: Number(decision.id), amount: decision.amount }];
  }
  return submitOperation({
    method: 'POST',
    path: kind === 'receipt' ? '/accounting/party-receipts' : '/accounting/pump-payments',
    body: payload,
  });
}
