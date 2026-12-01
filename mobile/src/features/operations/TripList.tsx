import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery } from '@tanstack/react-query';

import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { GroupedRow } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { canManageTrips, canReadTrips, textOf, TRIP_STATUSES } from '@/features/operations/contract';
import { loadTrips } from '@/features/operations/operationsApi';
import { TripRow } from '@/features/operations/TripRow';
import { tripStatusKey } from '@/features/operations/tripPresentation';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

/** The trip tab. The API has no trip search, so the screen offers status filters only. */
export function TripList() {
  const { t } = useTranslation();
  const router = useRouter();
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

  const total = list.data?.pages[0]?.total;
  const header = {
    title: t(role === 'driver' ? 'driver.myTrips' : 'ops.tripsTitle'),
    subtitle: typeof total === 'number' ? t('ops.tripCount', { count: total }) : undefined,
    back: false,
    icon: 'trip' as const,
  };

  if (!allowed) {
    return (
      <AppScreen edges={['top']} header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }

  const items = list.data?.pages.flatMap((page) => page.items) ?? [];
  const error = list.error as ClassifiedError | null;
  const openNew = () => router.push('/(app)/trips/new');

  return (
    <AppScreen
      edges={['top']}
      header={header}
      padded={false}
      footer={manage ? <AppButton label={t('ops.addTrip')} trailing="›" onPress={openNew} /> : undefined}
    >
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} tintColor={colors.primary} colors={[colors.primary]} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap, paddingBottom: layout.stackGap }}>
            <FilterBar
              value={status}
              onChange={setStatus}
              options={[
                { id: 'all', label: t('ops.all') },
                ...TRIP_STATUSES.map((item) => ({ id: item, label: t(tripStatusKey[item]) })),
              ]}
            />
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState
                icon="trip"
                title={t('ops.emptyTitle')}
                body={t('ops.tripsEmptyBody')}
                action={manage ? { label: t('ops.addTrip'), onPress: openNew } : undefined}
              />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <TripRow trip={item} role={role} onPress={() => router.push(`/(app)/trips/${textOf(item, 'id')}`)} />
          </GroupedRow>
        )}
        ListFooterComponent={
          list.hasNextPage ? (
            <View style={{ paddingTop: space.md }}>
              <AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} />
            </View>
          ) : undefined
        }
      />
    </AppScreen>
  );
}
