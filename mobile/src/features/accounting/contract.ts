export function canReadAccounting(permissions: string[]): boolean {
  return permissions.includes('accounting.read');
}

export function canManageAccounting(permissions: string[]): boolean {
  return permissions.includes('accounting.manage');
}

export function canManagePartyLedger(permissions: string[]): boolean {
  return permissions.includes('ledger.party.manage') || permissions.includes('accounting.manage');
}

export function canManagePumpLedger(permissions: string[]): boolean {
  return permissions.includes('ledger.pump.manage') || permissions.includes('accounting.manage');
}

export function hasPermission(permissions: string[], ...names: string[]): boolean {
  return names.some((name) => permissions.includes(name));
}

export type StatementKind = 'payment' | 'fastag' | 'capital' | 'current';

/** Client gate for statement deep links. The server remains authoritative. Drivers have none of these. */
export function canReadStatement(kind: StatementKind, permissions: string[]): boolean {
  if (kind === 'payment') {
    return hasPermission(permissions, 'accounting.read', 'accounting.manage');
  }
  if (kind === 'fastag') {
    return hasPermission(permissions, 'fastag.read', 'fastag.manage');
  }
  return hasPermission(permissions, 'capital.read', 'capital.manage');
}

/** Recognised receivables outstanding from the ageing report. Null means the report did not return a total. */
export function reportOutstanding(report: Record<string, unknown> | null): string | null {
  const value = report?.total_outstanding;
  return typeof value === 'string' && value.trim() !== '' ? value : null;
}

export function unallocatedCounts(payload: Record<string, unknown> | null): { receipts: number; payments: number } {
  const receipts = Array.isArray(payload?.party_receipts) ? payload.party_receipts.length : 0;
  const payments = Array.isArray(payload?.pump_payments) ? payload.pump_payments.length : 0;
  return { receipts, payments };
}

/** Live bank sync and GPS stay off. Statement import and manual wallet entries use the existing API. */
export function liveProviderEnabled(): false {
  return false;
}

/** Vehicle-fixed posting stays closed while annual recognition timing is unresolved (B-21). */
export function fixedExpensePostingOffered(): false {
  return false;
}

export type AllocationDecision =
  | { status: 'omit' }
  | { status: 'include'; id: string; amount: string }
  | { status: 'incomplete' };

/** A half-filled allocation is rejected. Both fields empty means no allocation. */
export function allocationDecision(id: string, amount: string): AllocationDecision {
  const trimmedId = id.trim();
  const trimmedAmount = amount.trim();
  if (trimmedId === '' && trimmedAmount === '') {
    return { status: 'omit' };
  }
  if (trimmedId === '' || trimmedAmount === '') {
    return { status: 'incomplete' };
  }
  return { status: 'include', id: trimmedId, amount: trimmedAmount };
}

export function explicitAllocation(id: string, amount: string): { id: string; amount: string } | null {
  const decision = allocationDecision(id, amount);
  return decision.status === 'include' ? { id: decision.id, amount: decision.amount } : null;
}

export function emiBreakdownPending(principal: string, interest: string): boolean {
  return principal.trim() === '' && interest.trim() === '';
}

export function walletEffect(kind: 'recharge' | 'toll'): 'wallet_increase' | 'toll_expense' {
  return kind === 'recharge' ? 'wallet_increase' : 'toll_expense';
}

/** Distribution runs stay closed while partner loss and rounding rules are unresolved. */
export function distributionPostingOffered(): false {
  return false;
}
