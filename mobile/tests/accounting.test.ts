import { tabsForRole } from '@/navigation/shell';
import { newIdempotencyKey } from '@/features/operations/contract';
import {
  allocationDecision,
  distributionPostingOffered,
  emiBreakdownPending,
  explicitAllocation,
  fixedExpensePostingOffered,
  liveProviderEnabled,
  reportOutstanding,
  unallocatedCounts,
  walletEffect,
} from '@/features/accounting/contract';

describe('accounting rules', () => {
  it('keeps recognised receivables as the report string', () => {
    expect(reportOutstanding({ total_outstanding: '1500.00' })).toBe('1500.00');
    expect(reportOutstanding(null)).toBeNull();
  });

  it('does not fold unallocated receipts into a profit figure', () => {
    expect(unallocatedCounts({ party_receipts: [{ id: 1 }], pump_payments: [] })).toEqual({ receipts: 1, payments: 0 });
  });

  it('allocates only when both the document and the amount are present', () => {
    expect(explicitAllocation('12', '100.00')).toEqual({ id: '12', amount: '100.00' });
    expect(explicitAllocation('', '100.00')).toBeNull();
    expect(allocationDecision('12', '')).toEqual({ status: 'incomplete' });
  });

  it('leaves an unknown EMI split pending', () => {
    expect(emiBreakdownPending('', '')).toBe(true);
    expect(emiBreakdownPending('800.00', '200.00')).toBe(false);
  });

  it('treats recharge and toll as different wallet effects', () => {
    expect(walletEffect('recharge')).toBe('wallet_increase');
    expect(walletEffect('toll')).toBe('toll_expense');
  });

  it('keeps live providers, capitalization posting and distribution closed', () => {
    expect(liveProviderEnabled()).toBe(false);
    expect(fixedExpensePostingOffered()).toBe(false);
    expect(distributionPostingOffered()).toBe(false);
  });

  it('keeps the same idempotency key until the request succeeds', () => {
    const first = newIdempotencyKey();
    expect(first).toBe(first);
    expect(newIdempotencyKey()).not.toBe(first);
  });

  it('hides accounts from drivers', () => {
    expect(tabsForRole('driver')).not.toContain('accounts');
    expect(tabsForRole('office_staff')).toContain('accounts');
  });
});
