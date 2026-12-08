import { create } from 'zustand';

import { secureStore } from '@/security/secureStore';

type Counts = Record<string, number>;
const keyFor = (companyId: number | string) => `tp.expense-category-usage.${companyId}`;

type UsageState = {
  company: string | null;
  counts: Counts;
  load: (companyId: number | string | null | undefined) => Promise<void>;
  used: (companyId: number | string | null | undefined, code: string | undefined) => void;
};

/**
 * How often each expense category was saved on this phone for one company. Only category codes and
 * counts are kept: no amounts and nothing about the trip.
 */
export const useCategoryUsage = create<UsageState>((set, get) => ({
  company: null,
  counts: {},
  async load(companyId) {
    if (companyId == null || get().company === String(companyId)) return;
    let counts: Counts = {};
    try {
      const stored = await secureStore.get(keyFor(companyId));
      counts = stored ? (JSON.parse(stored) as Counts) : {};
    } catch {
      counts = {};
    }
    set({ company: String(companyId), counts });
  },
  used(companyId, code) {
    if (companyId == null || !code) return;
    const counts = get().company === String(companyId) ? { ...get().counts } : {};
    counts[code] = (counts[code] ?? 0) + 1;
    set({ company: String(companyId), counts });
    void secureStore.set(keyFor(companyId), JSON.stringify(counts)).catch(() => undefined);
  },
}));

/** Codes in the order to offer them: most used first, then the usual order of the road. */
export function rankByUse(codes: string[], counts: Counts): string[] {
  return codes
    .map((code, index) => ({ code, index, uses: counts[code] ?? 0 }))
    .sort((a, b) => b.uses - a.uses || a.index - b.index)
    .map((item) => item.code);
}
