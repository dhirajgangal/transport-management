import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { collectionOf } from '@/features/masters/contract';
import { readableDate } from '@/features/masters/presentation';
import { stripDriverTree, textOf } from '@/features/operations/contract';
import { ApprovalBadge } from '@/features/operations/expenseApproval';
import { useEntryNames } from '@/features/operations/useEntryNames';
import { categoryName } from '@/features/shared/categoryName';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;

/** The diesel and expenses recorded against one trip. Tapping a row opens it, where it can be corrected. */
export function TripEntries({ tripId, diesel, expenses }: { tripId: number; diesel: boolean; expenses: boolean }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, authenticated } = useTenantScope();
  const nameOf = useEntryNames(authenticated);
  const read = async (path: string, key: string, signal?: AbortSignal) => {
    const response = await api.request<Row>({ method: 'GET', path, signal });
    return collectionOf(response.data, key).map((row) => stripDriverTree(row, role) as Row);
  };
  const fills = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-entries', 'diesel', tripId, role),
    enabled: authenticated && diesel,
    queryFn: ({ signal }) => read(`/diesel-entries?trip_id=${tripId}&per_page=100`, 'diesel_entries', signal),
    retry: false,
  });
  const costs = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-entries', 'expenses', tripId, role),
    enabled: authenticated && expenses,
    queryFn: ({ signal }) => read(`/trip-expenses?trip_id=${tripId}&per_page=100`, 'trip_expenses', signal),
    retry: false,
  });
  return (
    <>
      {diesel ? (
        <>
          <SectionHeader title={t('entry.dieselList')} />
          {fills.isLoading ? <SkeletonLoader rows={2} /> : null}
          {fills.isError ? <ErrorState onRetry={() => { void fills.refetch(); }} /> : null}
          {fills.data?.length === 0 ? <AppText muted>{t('ops.emptyTitle')}</AppText> : null}
          {fills.data && fills.data.length > 0 ? (
            <ListGroup>
              {fills.data.map((row) => (
                <ListItem
                  key={String(row.id)}
                  icon="diesel"
                  title={`${textOf(row, 'litres')} ${t('ops.litreUnit')}`}
                  subtitle={[readableDate(textOf(row, 'filled_on'), locale), nameOf('fuel_pumps', row.fuel_pump_id)].filter(Boolean).join(' · ')}
                  right={<><AppText weight="semibold" tabular>{formatInr(textOf(row, 'amount'))}</AppText>{textOf(row, 'verified_at') ? <StatusBadge label={t('ops.verified')} tone="success" /> : null}</>}
                  onPress={() => router.push(`/(app)/diesel/${String(row.id)}`)}
                />
              ))}
            </ListGroup>
          ) : null}
        </>
      ) : null}
      {expenses ? (
        <>
          <SectionHeader title={t('entry.expenseList')} />
          {costs.isLoading ? <SkeletonLoader rows={2} /> : null}
          {costs.isError ? <ErrorState onRetry={() => { void costs.refetch(); }} /> : null}
          {costs.data?.length === 0 ? <AppText muted>{t('ops.emptyTitle')}</AppText> : null}
          {costs.data && costs.data.length > 0 ? (
            <ListGroup>
              {costs.data.map((row) => (
                <ListItem
                  key={String(row.id)}
                  icon="expense"
                  title={categoryName(t, nameOf('expense_categories', row.expense_category_id)) || textOf(row, 'expense_name') || t('ops.expense')}
                  subtitle={readableDate(textOf(row, 'expense_date'), locale)}
                  right={<><AppText weight="semibold" tabular>{formatInr(textOf(row, 'amount'))}</AppText><ApprovalBadge status={textOf(row, 'approval_status')} /></>}
                  onPress={() => router.push(`/(app)/expenses/${String(row.id)}`)}
                />
              ))}
            </ListGroup>
          ) : null}
        </>
      ) : null}
    </>
  );
}
