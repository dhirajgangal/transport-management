import { useFeatures } from '@/features/subscription/useFeatures';
import { StatusBadge } from '@/components/StatusBadge';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { HistoryLink } from '@/features/activity/HistoryLink';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { sharePrivateAttachment } from '@/features/documents/privateFile';
import { asRecord } from '@/features/masters/contract';
import { readableDate } from '@/features/masters/presentation';
import { canEnterDiesel, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadDiesel, readClassified } from '@/features/operations/operationsApi';
import { useEntryNames } from '@/features/operations/useEntryNames';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { valueLabel } from '@/features/shared/labels';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export { DieselForm } from '@/features/operations/DieselForm';

export function DieselList() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel');
  const list = useInfiniteQuery({
    ...read,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadDiesel(role, pageParam, signal),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const data = read.enabled && !list.isError ? list.data : undefined;
  const total = data?.pages[0]?.total;
  const header = {
    title: t('ops.dieselTitle'),
    subtitle: typeof total === 'number' ? t('ops.entryCount', { count: total }) : undefined,
    fallback: '/(app)/home' as const,
    icon: 'diesel' as const,
  };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const items = data?.pages.flatMap((page) => page.items) ?? [];
  const error = readClassified(list.error);
  const canEnter = canEnterDiesel(permissions);
  const openNew = () => router.push('/(app)/diesel/new');
  return (
    <AppScreen header={header} padded={false} footer={!canEnter ? undefined : features.allows('/diesel/new') ? <AppButton label={t('ops.addDiesel')} trailing="›" onPress={openNew} /> : <InfoNote text={t('subscription.featureOff')} />}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState icon="diesel" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <ListItem
              icon="diesel"
              title={readableDate(textOf(item, 'filled_on'), locale) || t('ops.dieselTitle')}
              // The pump name has its own lines, so a long one wraps instead of being cut.
              subtitle={nameOf('fuel_pumps', item.fuel_pump_id) || undefined}
              detail={[`${textOf(item, 'litres')} ${t('ops.litreUnit')}`, nameOf('vehicles', item.vehicle_id), textOf(item, 'trip_number'), valueLabel(t, textOf(item, 'payment_mode'))].filter(Boolean).join(' · ')}
              right={<AppText weight="semibold" tabular>{formatInr(textOf(item, 'amount'))}</AppText>}
              onPress={() => router.push(`/(app)/diesel/${String(item.id)}`)}
            />
          </GroupedRow>
        )}
        ListFooterComponent={list.hasNextPage ? <View style={{ paddingTop: space.md }}><AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /></View> : undefined}
      />
    </AppScreen>
  );
}

export function DieselDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const [photoFailed, setPhotoFailed] = useState(false);
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel-entry', id);
  const entry = useQuery({
    ...read,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/diesel-entries/${id}`, signal });
      return asRecord(stripDriverTree(response.data.diesel_entry, role));
    },
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const [action, setAction] = useState<SheetAction | null>(null);
  const header = { title: t('ops.dieselTitle'), fallback: '/(app)/diesel' as const, icon: 'diesel' as const };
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
  return (
    <AppScreen scroll header={header}>
      <FinancialSummaryCard
        artwork={false}
        label={t('ops.amount')}
        value={formatInr(textOf(row, 'amount'))}
        note={`${textOf(row, 'litres')} ${t('ops.litreUnit')} · ${readableDate(textOf(row, 'filled_on'), locale)}`}
      />
      <AppCard>
        <FactRows
          facts={[
            { label: t('ops.vehicle'), value: nameOf('vehicles', row.vehicle_id) },
            { label: t('entry.trip'), value: textOf(row, 'trip_number') },
            { label: t('ops.pump'), value: nameOf('fuel_pumps', row.fuel_pump_id) },
            { label: t('ops.dieselRate'), value: formatInr(textOf(row, 'rate_per_litre')) },
            { label: t('ops.odometer'), value: textOf(row, 'odometer_reading') },
            { label: t('ops.paymentMode'), value: valueLabel(t, textOf(row, 'payment_mode')) },
            { label: t('ops.tank'), value: textOf(row, 'is_full_tank') === 'true' ? t('ops.full') : t('ops.notFull') },
            { label: t('ops.notes'), value: textOf(row, 'notes') },
          ]}
        />
      </AppCard>
      {receipt ? <AppButton label={t('ops.photo')} icon="document" variant="secondary" onPress={() => { setPhotoFailed(false); void sharePrivateAttachment(Number(receipt)).catch(() => setPhotoFailed(true)); }} /> : null}
      {photoFailed ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{t('error.body')}</AppText> : null}
      {textOf(row, 'verified_at') ? <StatusBadge label={t('ops.verified')} tone="success" /> : null}
      {!textOf(row, 'verified_at') && permissions.includes('diesel.manage') ? (
        <AppButton label={t('odometer.verifyDiesel')} onPress={() => setAction({ title: t('odometer.verifyDiesel'), path: `/diesel-entries/${id}/verify`, note: formatInr(textOf(row, 'amount')) })} />
      ) : null}
      {canEnterDiesel(permissions) && !(role === 'driver' && textOf(row, 'verified_at')) ? (
        <AppButton
          // A posted entry is corrected only with accounting rights; others may add a note or photo.
          label={t(row.posted === true && !permissions.includes('accounting.reverse') && !permissions.includes('accounting.manage') ? 'entry.editNotePhoto' : 'entry.edit')}
          icon="edit"
          variant="outline"
          onPress={() => router.push(`/(app)/diesel/new?edit=${id}`)}
        />
      ) : null}
      <HistoryLink subject="diesel_entry" id={id} />
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={() => entry.refetch()} />
    </AppScreen>
  );
}
