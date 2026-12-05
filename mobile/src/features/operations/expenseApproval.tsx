import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { FactRows } from '@/components/FactRows';
import { StatusBadge, type Tone } from '@/components/StatusBadge';
import { asRecord } from '@/features/masters/contract';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatInr } from '@/utils/money';

const states: Record<string, { key: 'expenseState.pending' | 'expenseState.approved' | 'expenseState.rejected'; tone: Tone }> = {
  pending: { key: 'expenseState.pending', tone: 'warning' },
  approved: { key: 'expenseState.approved', tone: 'success' },
  rejected: { key: 'expenseState.rejected', tone: 'error' },
};

export function ApprovalBadge({ status }: { status: string }) {
  const { t } = useTranslation();
  const state = states[status];
  return state ? <StatusBadge label={t(state.key)} tone={state.tone} /> : null;
}

/** Server totals of the expenses this user may see: all of them, or one trip's. */
export function ExpenseTotals({ tripId }: { tripId?: number }) {
  const { t } = useTranslation();
  const { userId, companyId, authenticated } = useTenantScope();
  const totals = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'expenses', 'totals', tripId ?? 'all'),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trip-expenses?per_page=1${tripId ? `&trip_id=${tripId}` : ''}`, signal });
      return asRecord(response.data.totals);
    },
    retry: false,
  });
  const row = totals.data;
  if (!row) return null;
  return (
    <FactRows
      facts={[
        { label: t('expenseState.pendingTotal'), value: formatInr(textOf(row, 'pending_amount')) },
        { label: t('expenseState.approvedTotal'), value: formatInr(textOf(row, 'approved_amount')) },
        { label: t('expenseState.rejectedTotal'), value: formatInr(textOf(row, 'rejected_amount')) },
      ]}
    />
  );
}
