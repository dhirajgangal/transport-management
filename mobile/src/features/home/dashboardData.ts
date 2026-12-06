import { api } from '@/api/runtime';

export type Operations = {
  trips_by_status?: Record<string, number>;
  diesel_entries_today?: number;
  trip_expenses_today?: number;
  diesel_amount_mtd?: string;
};

export async function loadOperations(signal?: AbortSignal): Promise<Operations> {
  const response = await api.request<{ operations?: Operations }>({ method: 'GET', path: '/dashboard/operations', signal });
  return response.data.operations ?? {};
}

export type Period = 'month' | 'last';

/** Calendar month in the company's business time zone, as the report's own date filters. */
export function periodRange(period: Period, now = new Date()): { from: string; to: string } {
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
  const [year, month] = today.split('-').map(Number);
  if (period === 'month') {
    return { from: `${today.slice(0, 7)}-01`, to: today };
  }
  const end = new Date(Date.UTC(year, month - 1, 0)).toISOString().slice(0, 10);
  return { from: `${end.slice(0, 7)}-01`, to: end };
}
