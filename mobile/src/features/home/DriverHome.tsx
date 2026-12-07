import { RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { useFeatures } from '@/features/subscription/useFeatures';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { Appear } from '@/components/Motion';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { entryActionArtwork, entryActionLabelKey } from '@/features/home/entryActions';
import { useRefreshOnFocus } from '@/features/home/useRefreshOnFocus';
import { TileGrid } from '@/features/home/QuickActions';
import { canReadTrips, textOf } from '@/features/operations/contract';
import { loadRecentTrips, loadTrips } from '@/features/operations/operationsApi';
import { TripRow } from '@/features/operations/TripRow';
import { RouteTimeline } from '@/features/operations/RouteTimeline';
import { isRoundTrip, tripPlaces, tripRoute, tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';
import { modulesForRole, quickActionsFor } from '@/navigation/shell';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, space } from '@/theme/tokens';

/**
 * The driver's home: the trip to work on, the two entries made on the road, and recent trips. It
 * reads only trip lists, which are stripped of freight, party and other drivers' details.
 */
export function DriverHome() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const { colors } = useTheme();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const readable = authenticated && canReadTrips(permissions);
  // Keyed under `trips`, so starting, completing or saving a trip refreshes this screen too.
  const running = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-running', role),
    enabled: readable,
    queryFn: ({ signal }) => loadTrips({ page: 1, status: 'in_progress', role }, signal),
    retry: false,
  });
  const nothingRunning = running.isSuccess && running.data.items.length === 0;
  // The next assigned trip matters only while nothing is on the road.
  const assigned = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-next', role),
    enabled: readable && nothingRunning,
    queryFn: ({ signal }) => loadTrips({ page: 1, status: 'assigned', role }, signal),
    retry: false,
  });
  const recent = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-recent', role),
    enabled: authenticated,
    queryFn: ({ signal }) => loadRecentTrips(role, signal),
    retry: false,
  });

  const onRoad = running.data?.items ?? [];
  const current = onRoad[0] ?? (nothingRunning ? assigned.data?.items[0] : undefined);
  const loading = running.isLoading || (nothingRunning && assigned.isLoading);
  const failed = running.isError || (nothingRunning && assigned.isError);
  const status = current ? textOf(current, 'status') : '';
  const statusKey = tripStatusLabelKey(status);
  const vehicle = current ? textOf(current, 'vehicle_registration_snapshot') : '';
  // An expense needs a trip. It is filled in only when exactly one trip is on the road.
  const onlyRunning = onRoad.length === 1 && running.data?.total !== undefined && (running.data.total ?? 1) <= 1 ? textOf(onRoad[0], 'id') : '';
  const quick = quickActionsFor(permissions).filter((action) => features.allows(action.href));
  const trips = recent.data?.items ?? [];
  const refresh = () => {
    void recent.refetch();
    if (readable) { void running.refetch(); }
    if (readable && nothingRunning) { void assigned.refetch(); }
  };
  useRefreshOnFocus(refresh);
  const currentId = current && !failed ? textOf(current, 'id') : '';

  return (
    <AppScreen
      scroll
      edges={['top']}
      header={{
        title: t('home.greeting', { name: user?.name ?? '' }),
        subtitle: active?.company.name ?? '',
        back: false,
        icon: 'truck',
      }}
      refreshControl={
        <RefreshControl {...refreshColors}
          refreshing={running.isRefetching || assigned.isRefetching || recent.isRefetching}
          onRefresh={refresh}
        />
      }
    >
      {loading ? <SkeletonLoader variant="detail" rows={1} /> : null}
      {failed ? <ErrorState onRetry={() => { void running.refetch(); if (nothingRunning) { void assigned.refetch(); } }} /> : null}
      {current && !failed ? (
        <Appear>
        <AppCard variant="premium" style={{ gap: space.sm }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.md }}>
            <AppText variant="label" muted style={{ flex: 1 }}>{t(status === 'in_progress' ? 'driver.currentTrip' : 'driver.nextTrip')}</AppText>
            <StatusBadge label={statusKey ? t(statusKey) : status} tone={tripStatusTone(status)} />
          </View>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: space.sm }}>
            <KitIcon name="route" size={iconSize.md} color={colors.primaryText} />
            <AppText variant="display" style={{ flex: 1 }}>{tripRoute(current) || t('ops.noRoute')}</AppText>
          </View>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space.sm }}>
            {isRoundTrip(tripPlaces(current)) ? <StatusBadge label={t('ops.roundTrip')} tone="neutral" /> : null}
            <AppText variant="caption" muted style={{ flexShrink: 1 }}>{textOf(current, 'trip_number') || `#${String(current.id)}`}</AppText>
          </View>
          {tripPlaces(current).length >= 3 ? <RouteTimeline places={tripPlaces(current)} /> : null}
          {vehicle ? (
            <View accessible accessibilityLabel={`${t('dash.vehicle')} ${vehicle}`} style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm }}>
              <KitIcon name="truck" size={iconSize.md} color={colors.primaryText} />
              <AppText variant="heading" tabular style={{ flex: 1 }}>{vehicle}</AppText>
            </View>
          ) : null}
          {onRoad.length > 1 ? <AppText variant="caption" muted>{t('driver.moreRunning', { count: running.data?.total ?? onRoad.length })}</AppText> : null}
          <AppButton label={t('driver.openTrip')} trailing="›" onPress={() => router.push(`/(app)/trips/${textOf(current, 'id')}`)} style={{ marginTop: space.xs }} />
        </AppCard>
        </Appear>
      ) : null}
      {!loading && !failed && !current && readable ? <EmptyState plain scene="homeDriver" icon="trip" title={t('driver.noTripTitle')} body={t('driver.noTripBody')} /> : null}

      {quick.length > 0 ? (
        <>
          <SectionHeader title={t('dashboard.modules')} />
          <TileGrid
            columns={2}
            large
            tiles={[
              ...quick.map((item) => ({
                key: item.id as string,
                label: t(entryActionLabelKey[item.id]),
                art: entryActionArtwork[item.id],
                onPress: () => router.push(item.id === 'expense' && onlyRunning ? `/(app)/expenses/new?trip=${onlyRunning}` : item.href),
              })),
              // Delivery updates belong to a trip, so the tile waits for one.
              ...(currentId ? [{ key: 'delivery', label: t('dash.delivery'), art: 'route' as const, onPress: () => router.push(`/(app)/trips/${currentId}/stops`) }] : []),
              // The driver's own pay and advances; trip advances stay with the office.
              { key: 'pay', label: t('dash.myPay'), art: 'income' as const, onPress: () => router.push('/(app)/pay') },
            ]}
          />
          <InfoNote text={t('driver.safetyNote')} />
        </>
      ) : null}

      <SectionHeader title={t('dashboard.today')} action={{ label: t('dashboard.seeAll'), onPress: () => router.push('/(app)/trips') }} />
      {recent.isLoading ? <SkeletonLoader rows={3} /> : null}
      {recent.isError ? <ErrorState onRetry={() => { void recent.refetch(); }} /> : null}
      {recent.isSuccess && trips.length === 0 ? <EmptyState scene="trips" plain icon="trip" title={t('ops.emptyTitle')} body={t('dashboard.noWork')} /> : null}
      {trips.length > 0 ? (
        <ListGroup>
          {trips.map((item) => (
            <TripRow key={textOf(item, 'id')} trip={item} role={role} onPress={() => router.push(`/(app)/trips/${textOf(item, 'id')}`)} />
          ))}
        </ListGroup>
      ) : null}

      <SectionHeader title={t('dashboard.allModules')} />
      <TileGrid tiles={modulesForRole(role).map((item) => ({ key: item.id, label: t(`modules.${item.id}`), icon: item.icon, onPress: () => router.push(item.href) }))} />
    </AppScreen>
  );
}
