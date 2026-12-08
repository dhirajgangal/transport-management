import { useFeatures } from '@/features/subscription/useFeatures';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { HistoryLink } from '@/features/activity/HistoryLink';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { sharePrivateAttachment } from '@/features/documents/privateFile';
import { asRecord } from '@/features/masters/contract';
import { readableDate } from '@/features/masters/presentation';
import { ApprovalBadge, ExpenseTotals } from '@/features/operations/expenseApproval';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { canEnterExpenses, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadExpenses, readClassified } from '@/features/operations/operationsApi';
import { useEntryNames } from '@/features/operations/useEntryNames';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { categoryName } from '@/features/shared/categoryName';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export { ExpenseForm } from '@/features/operations/ExpenseForm';

export function ExpenseList() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const allowed = authenticated && (canEnterExpenses(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'expenses');
  const [status, setStatus] = useState('all');
  const list = useInfiniteQuery({
    ...read,
    queryKey: [...read.queryKey, status],
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadExpenses(role, pageParam, signal, status === 'all' ? '' : status),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const data = read.enabled && !list.isError ? list.data : undefined;
  const total = data?.pages[0]?.total;
  const header = {
    title: t('ops.expensesTitle'),
    subtitle: typeof total === 'number' ? t('ops.entryCount', { count: total }) : undefined,
    fallback: '/(app)/home' as const,
    icon: 'expense' as const,
  };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const items = data?.pages.flatMap((page) => page.items) ?? [];
  const error = readClassified(list.error);
  const canEnter = canEnterExpenses(permissions);
  const openNew = () => router.push('/(app)/expenses/new');
  return (
    <AppScreen header={header} padded={false} footer={!canEnter ? undefined : features.allows('/expenses/new') ? <AppButton label={t('ops.addExpense')} trailing="›" onPress={openNew} /> : <InfoNote text={t('subscription.featureOff')} />}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            <AppCard><ExpenseTotals /></AppCard>
            <FilterBar value={status} onChange={setStatus} options={[
              { id: 'all', label: t('expenseState.all') },
              { id: 'pending', label: t('expenseState.pending') },
              { id: 'approved', label: t('expenseState.approved') },
              { id: 'rejected', label: t('expenseState.rejected') },
            ]} />
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState icon="expense" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <ListItem
              icon="expense"
              title={categoryName(t, nameOf('expense_categories', item.expense_category_id)) || textOf(item, 'expense_name') || t('ops.expense')}
              subtitle={[readableDate(textOf(item, 'expense_date'), locale), textOf(item, 'trip_number')].filter(Boolean).join(' · ')}
              right={
                <View style={{ alignItems: 'flex-end', gap: space.xs }}>
                  <AppText weight="semibold" tabular>{formatInr(textOf(item, 'amount'))}</AppText>
                  <ApprovalBadge status={textOf(item, 'approval_status')} />
                </View>
              }
              onPress={() => router.push(`/(app)/expenses/${String(item.id)}`)}
            />
          </GroupedRow>
        )}
        ListFooterComponent={list.hasNextPage ? <View style={{ paddingTop: space.md }}><AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /></View> : undefined}
      />
    </AppScreen>
  );
}

export function ExpenseDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const [photoFailed, setPhotoFailed] = useState(false);
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterExpenses(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'expense', id);
  const entry = useQuery({
    ...read,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trip-expenses/${id}`, signal });
      return asRecord(stripDriverTree(response.data.trip_expense, role));
    },
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const client = useQueryClient();
  const [action, setAction] = useState<SheetAction | null>(null);
  const header = { title: t('ops.expensesTitle'), fallback: '/(app)/expenses' as const, icon: 'expense' as const };
  const denied = <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  if (!allowed) {
    return denied;
  }
  if (!read.enabled || entry.isLoading) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  const error = readClassified(entry.error);
  if (entry.isError || !entry.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated') {
      return denied;
    }
    return <AppScreen header={header}><ErrorState onRetry={() => { void entry.refetch(); }} /></AppScreen>;
  }
  const row = entry.data;
  const receipt = textOf(row, 'receipt_attachment_id');
  const state = textOf(row, 'approval_status');
  const decides = state === 'pending' && permissions.includes('expenses.manage');
  const refresh = async () => {
    await entry.refetch();
    for (const name of ['expenses', 'trip-report', 'trip-settlement', 'advance-settlement']) {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  return (
    <AppScreen scroll header={header}>
      <FinancialSummaryCard
        artwork={false}
        label={categoryName(t, nameOf('expense_categories', row.expense_category_id)) || t('ops.amount')}
        value={formatInr(textOf(row, 'amount'))}
        note={readableDate(textOf(row, 'expense_date'), locale)}
      />
      <ApprovalBadge status={state} />
      {state === 'pending' && !decides ? <InfoNote text={t('expenseState.awaiting')} /> : null}
      <AppCard>
        <FactRows
          facts={[
            { label: t('expenseState.reason'), value: textOf(row, 'rejection_reason') },
            { label: t('ops.expenseName'), value: textOf(row, 'expense_name') },
            { label: t('ops.description'), value: textOf(row, 'expense_description') },
            { label: t('entry.trip'), value: textOf(row, 'trip_number') },
            { label: t('ops.notes'), value: textOf(row, 'notes') },
          ]}
        />
      </AppCard>
      {receipt ? <AppButton label={t('ops.photo')} icon="document" variant="secondary" onPress={() => { setPhotoFailed(false); void sharePrivateAttachment(Number(receipt)).catch(() => setPhotoFailed(true)); }} /> : null}
      {photoFailed ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{t('error.body')}</AppText> : null}
      {decides ? (
        <>
          <AppButton label={t('expenseState.approve')} onPress={() => setAction({
            title: t('expenseState.approve'), path: `/trip-expenses/${id}/approve`, note: formatInr(textOf(row, 'amount')),
          })} />
          <AppButton label={t('expenseState.reject')} variant="dangerSoft" onPress={() => setAction({
            title: t('expenseState.reject'), path: `/trip-expenses/${id}/reject`, note: formatInr(textOf(row, 'amount')), danger: true,
            fields: [{ key: 'reason', label: t('expenseState.reason'), type: 'text' }],
          })} />
        </>
      ) : null}
      {canEnterExpenses(permissions) && row.locked !== true && (role !== 'driver' || state === 'pending') ? (
        <AppButton label={t('entry.edit')} icon="edit" variant="outline" onPress={() => router.push(`/(app)/expenses/new?edit=${id}`)} />
      ) : null}
      <HistoryLink subject="trip_expense" id={id} />
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={refresh} />
    </AppScreen>
  );
}
