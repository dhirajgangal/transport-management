import { FlatList, Pressable, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { StatusBadge } from '@/components/StatusBadge';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { canManageTrips, canReadTrips, textOf, TRIP_STATUSES } from '@/features/operations/contract';
import { loadTrips } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';

const statusKey: Record<string, string> = {
  draft: 'ops.draft',
  assigned: 'ops.assigned',
  in_progress: 'ops.inProgress',
  completed: 'ops.completed',
  verified: 'ops.verified',
  cancelled: 'ops.cancelled',
};

export function TripList() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const [status, setStatus] = useState('all');
  const allowed = authenticated && canReadTrips(permissions);
  const manage = canManageTrips(permissions);
  const list = useInfiniteQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', status, role),
    enabled: allowed,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadTrips({ page: pageParam, status, role }, signal),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });

  if (!allowed) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }

  const items = list.data?.pages.flatMap((page) => page.items) ?? [];
  const total = list.data?.pages[0]?.total;
  const error = list.error as ClassifiedError | null;

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => { void list.refetch(); }} tintColor={colors.primary} />}
        contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}
        ListHeaderComponent={
          <View style={{ gap: 12 }}>
            <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.tripsTitle')}</AppText>
            <AppText muted>{t('ops.noSearch')}</AppText>
            {typeof total === 'number' ? <AppText muted>{String(total)}</AppText> : null}
            <ChoiceChips
              value={status}
              onChange={setStatus}
              options={[
                { id: 'all', label: t('ops.all') },
                ...TRIP_STATUSES.map((item) => ({ id: item, label: t(statusKey[item] as 'ops.draft') })),
              ]}
            />
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <LoadingState /> : null}
            {!list.isLoading && items.length === 0 && !error ? <EmptyState title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item }) => {
          const tripStatus = textOf(item, 'status');
          const route = [textOf(item, 'origin_name_snapshot'), textOf(item, 'destination_name_snapshot')].filter(Boolean).join(' → ');
          return (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push(`/(app)/trips/${String(item.id)}`)}
              style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 8 }}
            >
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}>
                <AppText weight="bold" style={{ flex: 1 }}>{textOf(item, 'trip_number') || `#${String(item.id)}`}</AppText>
                <StatusBadge label={t((statusKey[tripStatus] ?? 'ops.draft') as 'ops.draft')} />
              </View>
              <AppText muted>{textOf(item, 'vehicle_registration_snapshot') || t('ops.vehicle')}</AppText>
              {route ? <AppText>{route}</AppText> : null}
              {role !== 'driver' && textOf(item, 'driver_name_snapshot') ? <AppText muted>{textOf(item, 'driver_name_snapshot')}</AppText> : null}
            </Pressable>
          );
        }}
        ListFooterComponent={
          list.hasNextPage ? (
            <AppButton label={t('ops.loadMore')} variant="secondary" onPress={() => { void list.fetchNextPage(); }} />
          ) : undefined
        }
      />
      {manage ? (
        <View style={{ padding: 18, paddingBottom: 12 }}>
          <AppButton label={t('ops.addTrip')} onPress={() => router.push('/(app)/trips/new')} />
        </View>
      ) : null}
    </View>
  );
}
