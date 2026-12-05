/** Protocol 1.0 allowlist. Must match App\Domain\Sync\Enums\SyncOperationType. */
export const SYNC_ALLOWLIST = [
  'trip.create',
  'trip.start',
  'trip.complete',
  'trip.cancel',
  'trip_load.create',
  'diesel.create',
  'trip_expense.create',
  'vehicle_expense.enter',
  'odometer.create',
  'trip_advance.create',
] as const;

export const ONLINE_ONLY_OPERATIONS = [
  'party_receipt.post',
  'pump_payment.post',
  'payment_account.transfer',
  'salary.pay',
  'loan.emi',
  'cash_credit.drawdown',
  'cash_credit.repay',
  'cash_credit.interest',
  'journal.post',
  'capital.mutate',
  'journal.reverse',
  'distribution.post',
  'period.close',
  'subscription.pay',
] as const;

export const PUSH_BATCH_LIMIT = 50;
export const PULL_PAGE_LIMIT = 100;

export type QueueState = 'pending' | 'blocked_dependency' | 'applied' | 'conflict' | 'rejected';

export type LocalOperation = {
  operation_uuid: string;
  operation_type: string;
  client_entity_uuid: string | null;
  depends_on_operation_uuid: string | null;
  payload_json: string;
  state: QueueState;
};

export type PushResult = {
  operation_uuid: string;
  status: string;
  server_entity_id?: number | null;
  replayed?: boolean;
  error_code?: string | null;
};

const DRIVER_CACHE_FIELDS = ['freight_amount', 'freight', 'profit', 'profit_amount', 'party_balance', 'pump_balance', 'opening_balance', 'credit_limit'];

export function isAllowlisted(operationType: string): boolean {
  return (SYNC_ALLOWLIST as readonly string[]).includes(operationType);
}

export function isOnlineOnly(operationType: string): boolean {
  return (ONLINE_ONLY_OPERATIONS as readonly string[]).includes(operationType) || !isAllowlisted(operationType);
}

export function orderForPush(operations: LocalOperation[]): LocalOperation[] {
  const pending = operations.filter((row) => row.state === 'pending' || row.state === 'blocked_dependency');
  const byId = new Map(pending.map((row) => [row.operation_uuid, row]));
  const seen = new Set<string>();
  const ordered: LocalOperation[] = [];
  function visit(row: LocalOperation): void {
    if (seen.has(row.operation_uuid)) return;
    const parent = row.depends_on_operation_uuid ? byId.get(row.depends_on_operation_uuid) : undefined;
    if (parent) visit(parent);
    seen.add(row.operation_uuid);
    ordered.push(row);
  }
  for (const row of pending) visit(row);
  return ordered.slice(0, PUSH_BATCH_LIMIT);
}

export function applyAcknowledgements(operations: LocalOperation[], results: PushResult[]): LocalOperation[] {
  const byUuid = new Map(results.map((result) => [result.operation_uuid, result]));
  return operations.map((row) => {
    const result = byUuid.get(row.operation_uuid);
    if (!result) return row;
    // A replayed answer carries the first outcome, so a replayed refusal is still a refusal.
    if (result.status === 'applied') {
      return { ...row, state: 'applied' as const };
    }
    if (result.status === 'conflict' || result.error_code === 'sync_idempotency_payload_conflict' || result.error_code === 'sync_stale_version') {
      return { ...row, state: 'conflict' as const };
    }
    if (result.status === 'blocked_dependency') {
      return { ...row, state: 'blocked_dependency' as const };
    }
    if (result.status === 'rejected') {
      return { ...row, state: 'rejected' as const };
    }
    return row;
  });
}

export function nextCursorAfterCommit(applied: boolean, nextCursor: string | null): string | null {
  return applied ? nextCursor : null;
}

export function resolutionAllowed(supported: string[], action: string, financial: boolean): boolean {
  if (financial && action !== 'review') return false;
  if (supported.length === 0) return action !== '';
  return supported.includes(action);
}

export function stripUnauthorizedCache(role: string, payload: Record<string, unknown>): Record<string, unknown> {
  if (role !== 'driver') return payload;
  const copy = { ...payload };
  for (const field of DRIVER_CACHE_FIELDS) delete copy[field];
  return copy;
}

export function sameOperationRetry(previousUuid: string, nextUuid: string): boolean {
  return previousUuid === nextUuid;
}
