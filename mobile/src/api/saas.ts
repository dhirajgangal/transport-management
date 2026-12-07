import type { ApiCaller } from '@/api/client';
import type { EntitlementState } from '@/features/subscription/features';

export type PlanLimits = { vehicles: number | null; drivers: number | null; users: number | null; storage_bytes: number | null };
export type Plan = {
  id: number;
  name: string;
  description: string | null;
  current_version: { price_monthly: string | null; price_yearly: string | null; trial_enabled: boolean; trial_days: number | null; limits: PlanLimits } | null;
};
export type Subscription = {
  status: string;
  plan_id: number;
  plan_name: string | null;
  billing_interval: string | null;
  price_snapshot: string | null;
  trial_ends_at: string | null;
  current_period_end: string | null;
  /** Free access granted by TransportPro. Absent from an older server. */
  is_complimentary?: boolean;
  access_type?: string;
};
export type Current = {
  subscription: Subscription | null;
  entitlements: { mode: string; allows_operational_access: boolean; deny_code: string | null };
};
export type Usage = { usage: PlanLimits; limits: PlanLimits; over_limit: Record<string, boolean> };
export type Invoice = { uuid: string; invoice_number: string; total: string; status: string; issued_at: string | null };
export type Ticket = { id: number; number: string; subject: string; priority: string; status: string; updated_at: string | null };
export type TicketDetail = Ticket & {
  resolution: string | null;
  messages: { id: number; body: string; author_name: string | null; author_side: 'platform' | 'tenant'; created_at: string | null }[];
};
export type Notice = { id: number; type: string; body: string; read: boolean; created_at: string | null };

const get = <T,>(api: ApiCaller, path: string) => api.request<T>({ method: 'GET', path }).then((result) => result.data);

export const saasApi = {
  current: (api: ApiCaller) => get<Current>(api, '/subscription/current'),
  entitlements: (api: ApiCaller) => get<{ entitlements: EntitlementState }>(api, '/subscription/entitlements').then((data) => data.entitlements),
  usage: (api: ApiCaller) => get<Usage>(api, '/subscription/usage'),
  plans: (api: ApiCaller) => get<{ plans: Plan[] }>(api, '/subscription/plans').then((data) => data.plans),
  invoices: (api: ApiCaller) => get<{ invoices: Invoice[] }>(api, '/subscription/invoices').then((data) => data.invoices),
  tickets: (api: ApiCaller) => get<{ tickets: Ticket[] }>(api, '/support/tickets?per_page=50').then((data) => data.tickets),
  ticket: (api: ApiCaller, id: string) => get<{ ticket: TicketDetail }>(api, `/support/tickets/${Number(id)}`).then((data) => data.ticket),
  notices: (api: ApiCaller) => get<{ notifications: Notice[]; unread_count: number }>(api, '/notifications'),
};
