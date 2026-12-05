import { textOf } from '@/features/operations/contract';

/** Totals per payment mode, added in whole paise so no rounding is introduced. */
export function advanceTotalsByMode(rows: Record<string, unknown>[]): { mode: string; amount: string }[] {
  const totals = new Map<string, bigint>();
  for (const row of rows) {
    if (textOf(row, 'status') === 'reversed' || textOf(row, 'status') === 'cancelled') continue;
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(textOf(row, 'amount'));
    if (!match) continue;
    const mode = textOf(row, 'payment_mode') || 'other';
    totals.set(mode, (totals.get(mode) ?? BigInt(0)) + BigInt(match[1]) * BigInt(100) + BigInt((match[2] ?? '').padEnd(2, '0')));
  }
  return [...totals].map(([mode, paise]) => ({ mode, amount: `${paise / BigInt(100)}.${String(paise % BigInt(100)).padStart(2, '0')}` }));
}
