import { RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { entryActionArtwork, entryActionLabelKey } from '@/features/home/entryActions';
import { TileGrid } from '@/features/home/QuickActions';
import { canReadTrips, textOf } from '@/features/operations/contract';
import { loadRecentTrips, loadTrips } from '@/features/operations/operationsApi';
import { TripRow } from '@/features/operations/TripRow';
import { tripRoute, tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';
import { modulesForRole, quickActionsFor } from '@/navigation/shell';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/**
 * The driver's home: the trip to work on, the two entries made on the road, and recent trips. It
 * reads only trip lists, which are stripped of freight, party and other drivers' details.
 */
export function DriverHome() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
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
  const quick = quickActionsFor(permissions);
  const trips = recent.data?.items ?? [];

  return (
    <AppScreen
      scroll
      edges={['top']}
      header={{
        title: t('home.greeting', { name: user?.name ?? '' }),
        subtitle: [active?.company.name, vehicle].filter(Boolean).join(' • '),
        back: false,
        icon: 'truck',
      }}
      refreshControl={
        <RefreshControl
          refreshing={running.isRefetching || assigned.isRefetching || recent.isRefetching}
          onRefresh={() => {
            void recent.refetch();
            if (readable) { void running.refetch(); }
            if (readable && nothingRunning) { void assigned.refetch(); }
          }}
          tintColor={colors.primary}
          colors={[colors.primary]}
        />
      }
    >
      {loading ? <SkeletonLoader variant="detail" rows={1} /> : null}
      {failed ? <ErrorState onRetry={() => { void running.refetch(); if (nothingRunning) { void assigned.refetch(); } }} /> : null}
      {current && !failed ? (
        <AppCard style={{ gap: space.sm }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.md }}>
            <AppText variant="label" muted style={{ flex: 1 }}>{t(status === 'in_progress' ? 'driver.currentTrip' : 'driver.nextTrip')}</AppText>
            <StatusBadge label={statusKey ? t(statusKey) : status} tone={tripStatusTone(status)} />
          </View>
          <AppText variant="display">{textOf(current, 'trip_number') || `#${String(current.id)}`}</AppText>
          <AppText muted>{tripRoute(current) || t('ops.noRoute')}</AppText>
          {onRoad.length > 1 ? <AppText variant="caption" muted>{t('driver.moreRunning', { count: running.data?.total ?? onRoad.length })}</AppText> : null}
          <AppButton label={t('driver.openTrip')} trailing="›" onPress={() => router.push(`/(app)/trips/${textOf(current, 'id')}`)} style={{ marginTop: space.xs }} />
        </AppCard>
      ) : null}
      {!loading && !failed && !current && readable ? <EmptyState icon="trip" title={t('driver.noTripTitle')} body={t('driver.noTripBody')} /> : null}

      {quick.length > 0 ? (
        <>
          <SectionHeader title={t('dashboard.modules')} />
          <TileGrid
            columns={2}
            tiles={quick.map((item) => ({
              key: item.id,
              label: t(entryActionLabelKey[item.id]),
              image: entryActionArtwork[item.id],
              onPress: () => router.push(item.id === 'expense' && onlyRunning ? `/(app)/expenses/new?trip=${onlyRunning}` : item.href),
            }))}
          />
          <InfoNote text={t('driver.safetyNote')} />
        </>
      ) : null}

      <SectionHeader title={t('dashboard.today')} action={{ label: t('dashboard.seeAll'), onPress: () => router.push('/(app)/trips') }} />
      {recent.isLoading ? <SkeletonLoader rows={3} /> : null}
      {recent.isError ? <ErrorState onRetry={() => { void recent.refetch(); }} /> : null}
      {recent.isSuccess && trips.length === 0 ? <EmptyState icon="trip" title={t('ops.emptyTitle')} body={t('dashboard.noWork')} /> : null}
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
