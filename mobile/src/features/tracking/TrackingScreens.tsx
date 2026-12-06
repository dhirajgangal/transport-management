import { useState } from 'react';
import { Linking } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StateCard } from '@/components/StateCard';
import { StatusBadge } from '@/components/StatusBadge';
import { appDatabaseExecutor } from '@/database/client';
import { RouteMap } from '@/features/tracking/RouteMap';
import { dropPoints, pendingPoints, readState } from '@/gps/queue';
import { reconcileTracking, startTracking, stopTracking } from '@/gps/tracking';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { currentScope } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';

type Position = {
  vehicle_id: number;
  registration_number: string | null;
  trip_id: number | null;
  latitude: string;
  longitude: string;
  speed_mps: string | null;
  horizontal_accuracy_m: string | null;
  recorded_at: string;
  tracking_status: string;
  is_live: boolean;
};

const spot = (p: { latitude: string; longitude: string }) => ({ latitude: Number(p.latitude), longitude: Number(p.longitude) });
const clock = (iso: string) => new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const kilometres = (metres: string | null) => (metres === null ? '—' : `${(Number(metres.replaceAll(',', '')) / 1000).toFixed(2)} km`);

const canSeeFleet = (permissions: string[]) => permissions.includes('gps.read') || permissions.includes('gps.manage');

function useTenantQuery<T>(key: unknown[], path: string, enabled: boolean, refetchInterval?: number) {
  const { userId, companyId, authenticated } = useTenantScope();
  return useQuery({
    queryKey: tenantKey({ userId, companyId }, 'tracking', ...(key as string[])),
    enabled: authenticated && enabled,
    queryFn: async ({ signal }) => (await api.request<T>({ method: 'GET', path, signal })).data,
    retry: false,
    refetchInterval,
  });
}

/** Managers see the company's vehicles; a driver sees their own sharing controls. */
export function TrackingScreen() {
  const { permissions } = useTenantScope();
  return canSeeFleet(permissions) ? <FleetScreen /> : <SharingScreen />;
}

function FleetScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const online = useConnectivityStore((state) => state.online);
  const fleet = useTenantQuery<{ vehicles: Position[] }>(['fleet'], '/gps/vehicles', true, 30000);
  const rows = fleet.data?.vehicles ?? [];
  const live = rows.filter((row) => row.is_live).length;
  return (
    <AppScreen scroll header={{ title: t('track.fleetTitle'), subtitle: t('track.fleetSubtitle'), icon: 'tracking', fallback: '/(app)/home' }}
      footer={<AppButton label={t('track.mileage')} trailing="›" onPress={() => router.push('/(app)/tracking/mileage')} />}>
      {!online ? <InfoNote text={t('track.offlineView')} /> : null}
      {fleet.isError ? <ErrorState onRetry={() => { void fleet.refetch(); }} /> : fleet.isPending ? <SkeletonLoader /> : rows.length === 0 ? (
        <EmptyState scene="tracking" icon="truck" title={t('track.noneTitle')} body={t('track.noneBody')} />
      ) : (
        <>
          <RouteMap spots={rows.map(spot)} />
          <FinancialSummaryCard artwork={false} label={t('track.live')} value={String(live)} note={t('track.lastKnown', { count: rows.length - live })} />
          <ListGroup>
            {rows.map((row) => (
              <ListItem key={row.vehicle_id} icon="truck" title={row.registration_number ?? `#${row.vehicle_id}`} subtitle={clock(row.recorded_at)}
                right={<StatusBadge label={t(row.is_live ? 'track.live' : 'track.notLive')} tone={row.is_live ? 'success' : 'warning'} />}
                onPress={() => router.push(`/(app)/tracking/vehicle/${row.vehicle_id}`)} />
            ))}
          </ListGroup>
        </>
      )}
    </AppScreen>
  );
}

type History = { points: { latitude: string; longitude: string; recorded_at: string }[]; observed_distance_m: string | null };

function RouteHistory({ path, id }: { path: string; id: string }) {
  const { t } = useTranslation();
  const [day, setDay] = useState(() => new Date().toLocaleDateString('en-CA'));
  const from = new Date(`${day}T00:00:00`);
  const range = `?from=${encodeURIComponent(from.toISOString())}&to=${encodeURIComponent(new Date(from.getTime() + 86400000).toISOString())}&per_page=500`;
  const history = useTenantQuery<History>(['history', id, day], `${path}${range}`, true);
  const points = history.data?.points ?? [];
  return (
    <>
      <AppCard>
        <DateField label={t('track.day')} value={day} onChange={(value) => value && setDay(value)} />
      </AppCard>
      {history.isError ? <ErrorState onRetry={() => { void history.refetch(); }} /> : history.isPending ? <SkeletonLoader /> : points.length === 0 ? (
        <EmptyState scene="tracking" icon="route" title={t('track.noRouteTitle')} body={t('track.noRouteBody')} />
      ) : (
        <>
          <RouteMap path spots={points.map(spot)} />
          <AppCard>
            <FactRows facts={[
              { label: t('track.distance'), value: kilometres(history.data?.observed_distance_m ?? null) },
              { label: t('track.positions'), value: String(points.length) },
              { label: t('track.from'), value: clock(points[0]!.recorded_at) },
              { label: t('track.to'), value: clock(points[points.length - 1]!.recorded_at) },
            ]} />
          </AppCard>
          <InfoNote text={t('track.distanceNote')} />
        </>
      )}
    </>
  );
}

export function VehicleTrackingScreen({ vehicleId }: { vehicleId: string }) {
  const { t } = useTranslation();
  const { permissions } = useTenantScope();
  const latest = useTenantQuery<{ location: Position }>(['latest', vehicleId], `/gps/vehicles/${vehicleId}/latest`, true, 30000);
  const position = latest.data?.location;
  const header = { title: position?.registration_number ?? t('track.vehicleTitle'), subtitle: t('track.vehicleSubtitle'), icon: 'truck' as const, fallback: '/(app)/tracking' as const };
  return (
    <AppScreen scroll header={header}>
      {position ? (
        <AppCard>
          <FactRows facts={[
            { label: t('track.status'), value: t(position.is_live ? 'track.live' : 'track.notLive') },
            { label: t('track.updated'), value: clock(position.recorded_at) },
            { label: t('track.speed'), value: position.speed_mps === null ? '—' : `${(Number(position.speed_mps) * 3.6).toFixed(0)} km/h` },
            { label: t('track.accuracy'), value: position.horizontal_accuracy_m === null ? '—' : `±${Number(position.horizontal_accuracy_m).toFixed(0)} m` },
            { label: t('track.coordinates'), value: `${Number(position.latitude).toFixed(5)}, ${Number(position.longitude).toFixed(5)}` },
          ]} />
        </AppCard>
      ) : latest.isError ? <InfoNote text={t('track.noneBody')} /> : <SkeletonLoader />}
      {permissions.includes('gps.history') || permissions.includes('gps.manage') ? <RouteHistory id={`v${vehicleId}`} path={`/gps/vehicles/${vehicleId}/history`} /> : position ? <RouteMap spots={[spot(position)]} /> : null}
    </AppScreen>
  );
}

export function TripRouteScreen({ tripId }: { tripId: string }) {
  const { t } = useTranslation();
  return (
    <AppScreen scroll header={{ title: t('track.routeTitle'), subtitle: t('sync.tripNumber', { id: tripId }), icon: 'route', fallback: '/(app)/tracking' }}>
      <RouteHistory id={`t${tripId}`} path={`/gps/trips/${tripId}/route`} />
    </AppScreen>
  );
}

type Trip = { id: number; vehicle_id: number | null; status: string; trip_number?: string };

/** Consent, start and stop for the driver's own trip in progress. */
export function SharingScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const [agreeing, setAgreeing] = useState(false);
  const [denied, setDenied] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const allowed = authenticated && permissions.includes('gps.track');
  const local = useQuery({
    queryKey: ['public', 'tracking-local', useTenantScope().companyId],
    enabled: allowed,
    refetchInterval: 5000,
    queryFn: async () => {
      const db = appDatabaseExecutor();
      const scope = currentScope();
      if (!db || !scope) return { available: false, tripId: null as number | null, waiting: 0 };
      const state = await readState(db);
      const mine = state && state.company_id === scope.companyId && state.user_id === scope.userId && !state.stopping;
      return { available: true, tripId: mine ? state.trip_id : null, waiting: await pendingPoints(db, scope) };
    },
  });
  const trips = useTenantQuery<{ trips: Trip[] }>(['my-trips'], '/trips?status=in_progress&per_page=20', allowed);
  const config = useTenantQuery<{ configuration: { consent_policy_version: string } }>(['config'], '/gps/configuration', allowed);
  const trip = (trips.data?.trips ?? []).find((row) => row.status === 'in_progress' && row.vehicle_id !== null);
  const sharing = local.data?.tripId ?? null;
  const header = { title: t('track.sharingTitle'), subtitle: t('track.sharingSubtitle'), icon: 'tracking' as const, fallback: '/(app)/home' as const };

  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;

  const run = (work: () => Promise<void>) => {
    setBusy(true);
    setNotice('');
    void work()
      .catch((error: unknown) => setNotice(String((error as { message?: unknown } | null)?.message ?? t('error.body'))))
      .finally(() => {
        setBusy(false);
        void local.refetch();
      });
  };
  const agreeAndStart = () => run(async () => {
    setAgreeing(false);
    if (!trip || trip.vehicle_id === null || !config.data) return;
    // Anything still waiting goes first: a new consent replaces the old one.
    await reconcileTracking().catch(() => undefined);
    await api.request({ method: 'POST', path: '/gps/consents', body: { policy_version: config.data.configuration.consent_policy_version, informed: true } });
    setDenied((await startTracking({ id: trip.id, vehicle_id: trip.vehicle_id })) === 'denied');
  });
  const withdraw = () => run(async () => {
    await stopTracking('consent_withdrawn');
    await api.request({ method: 'POST', path: '/gps/consents/withdraw', body: { reason: 'driver_choice' } });
    const db = appDatabaseExecutor();
    const scope = currentScope();
    if (db && scope) await dropPoints(db, scope);
    setNotice(t('track.withdrawn'));
  });

  return (
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {notice ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{notice}</AppText> : null}
          {sharing !== null ? (
            <AppButton label={t('track.stop')} variant="dangerSoft" loading={busy} onPress={() => run(() => stopTracking('user_stopped'))} />
          ) : (
            <AppButton label={t('track.start')} trailing="›" loading={busy} disabled={!online || !trip || !config.data || local.data?.available !== true} onPress={() => setAgreeing(true)} />
          )}
        </>
      }
    >
      {denied ? (
        <>
          <StateCard icon="lock" tone="error" title={t('track.deniedTitle')} body={t('track.deniedBody')} />
          <AppButton label={t('track.openSettings')} variant="secondary" onPress={() => { void Linking.openSettings(); }} />
        </>
      ) : (
        <StateCard icon="route" title={t(sharing !== null ? 'track.onTitle' : 'track.offTitle')} body={t(sharing !== null ? 'track.onBody' : trip ? 'track.offBody' : 'track.noTrip')} />
      )}
      {local.data?.available === false ? <InfoNote text={t('offline.encryptionBlocked')} /> : null}
      {!online ? <InfoNote text={t('track.offlineQueue')} /> : null}
      <AppCard>
        <FactRows facts={[
          { label: t('track.trip'), value: sharing !== null ? t('sync.tripNumber', { id: sharing }) : trip ? t('sync.tripNumber', { id: trip.id }) : '—' },
          { label: t('track.waiting'), value: String(local.data?.waiting ?? 0) },
        ]} />
      </AppCard>
      {sharing !== null || trip ? <AppButton label={t('track.routeTitle')} variant="secondary" onPress={() => router.push(`/(app)/tracking/trip/${sharing ?? trip!.id}`)} /> : null}
      <InfoNote text={t('track.consentDraft')} />
      <AppButton label={t('track.withdraw')} variant="secondary" disabled={!online || busy} onPress={withdraw} />
      <ConfirmationDialog
        visible={agreeing}
        title={t('track.consentTitle')}
        body={`${t('track.consentBody')}\n\n${t('track.consentDraft')}`}
        confirmLabel={t('track.agree')}
        onConfirm={agreeAndStart}
        onCancel={() => setAgreeing(false)}
      />
    </AppScreen>
  );
}
