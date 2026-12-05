import { RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { getSubscriptionCurrent } from '@/api/auth';
import { api } from '@/api/runtime';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatisticCard, useCountUp } from '@/components/StatisticCard';
import { loadObject } from '@/features/accounting/accountingApi';
import { canReadAccounting, reportOutstanding } from '@/features/accounting/contract';
import { valueLabel } from '@/features/shared/labels';
import { DriverHome } from '@/features/home/DriverHome';
import { entryActionArtwork, entryActionLabelKey } from '@/features/home/entryActions';
import { TileGrid } from '@/features/home/QuickActions';
import { readPageMeta } from '@/features/masters/contract';
import { canManageTrips, textOf } from '@/features/operations/contract';
import { loadRecentTrips, loadTrips } from '@/features/operations/operationsApi';
import { TripRow } from '@/features/operations/TripRow';
import { modulesForRole, quickActionsFor } from '@/navigation/shell';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

/** One home route: a driver works from their trip, the business roles from the company's figures. */
export function OwnerDashboard() {
  const { role } = useTenantScope();
  return role === 'driver' ? <DriverHome /> : <BusinessHome />;
}

function BusinessHome() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const owner = role === 'owner';
  const modules = modulesForRole(role);
  const month = new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : locale === 'gu' ? 'gu-IN' : 'en-IN', {
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Kolkata',
  }).format(new Date());
  const subscription = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'subscription-current'),
    enabled: authenticated && owner && permissions.includes('subscription.read'),
    queryFn: async () => (await getSubscriptionCurrent(api)).data.subscription,
    retry: false,
  });
  const vehicles = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-vehicle-count'),
    enabled: authenticated && owner,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/vehicles?per_page=1', signal });
      return readPageMeta(response.meta).total;
    },
    retry: false,
  });
  const operations = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-operations'),
    enabled: authenticated && owner,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ operations: { active_trips?: number } }>({ method: 'GET', path: '/dashboard/operations', signal });
      return response.data.operations.active_trips;
    },
    retry: false,
  });
  const recent = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-recent', role),
    enabled: authenticated,
    queryFn: ({ signal }) => loadRecentTrips(role, signal),
    retry: false,
  });
  // Staff start from the completed trips that are waiting to be verified.
  const verifier = authenticated && role === 'office_staff' && canManageTrips(permissions);
  const toVerify = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-to-verify', role),
    enabled: verifier,
    queryFn: ({ signal }) => loadTrips({ page: 1, status: 'completed', role }, signal),
    retry: false,
  });
  const receivables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-receivables'),
    enabled: authenticated && owner && canReadAccounting(permissions),
    queryFn: async ({ signal }) => {
      const data = await loadObject('/accounting/reports/receivables', signal);
      const report = data.receivables_report;
      return reportOutstanding(report && typeof report === 'object' ? report as Record<string, unknown> : null);
    },
    retry: false,
  });
  const refreshing = vehicles.isRefetching || operations.isRefetching || subscription.isRefetching || recent.isRefetching || receivables.isRefetching || toVerify.isRefetching;
  const unavailable = t('dashboard.unavailableValue');
  const vehicleCount = useCountUp(vehicles.isError ? null : vehicles.data);
  const tripCount = useCountUp(operations.isError ? null : operations.data);
  const accountingAllowed = canReadAccounting(permissions);
  const outstandingKnown = accountingAllowed && !receivables.isError && !receivables.isLoading;
  const quick = quickActionsFor(permissions);
  const trips = recent.data?.items ?? [];

  return (
    <AppScreen
      scroll
      edges={['top']}
      header={{
        title: t('home.greeting', { name: user?.name ?? '' }),
        subtitle: `${active?.company.name ?? ''} • ${month}`,
        back: false,
        icon: 'truck',
        actions: [{ key: 'vehicles', icon: 'truck', label: t('modules.vehicles'), onPress: () => router.push('/(app)/vehicles') }],
      }}
      refreshControl={
        <RefreshControl {...refreshColors}
          refreshing={refreshing}
          onRefresh={() => {
            // `refetch` ignores `enabled`, so only the queries this role may run are repeated.
            void recent.refetch();
            if (owner) { void vehicles.refetch(); void operations.refetch(); void subscription.refetch(); }
            if (owner && accountingAllowed) { void receivables.refetch(); }
            if (verifier) { void toVerify.refetch(); }
          }}
        />
      }
    >
      {owner ? (
        <>
          <AnimatedPressable
            scale="card"
            disabled={!accountingAllowed}
            accessibilityLabel={`${t('dashboard.outstanding')} ${outstandingKnown ? formatInr(receivables.data ?? null) : t('dashboard.figureUnavailable')}`}
            onPress={() => router.push('/(app)/accounts')}
          >
            <FinancialSummaryCard
              label={t('dashboard.outstanding')}
              value={outstandingKnown ? formatInr(receivables.data ?? null) : unavailable}
              note={outstandingKnown ? t('accounts.recognisedOnly') : t('dashboard.figureUnavailable')}
            />
          </AnimatedPressable>
          <View style={{ flexDirection: 'row', gap: layout.stackGap }}>
            <StatisticCard label={t('dashboard.totalVehicles')} value={countText(vehicleCount, unavailable)} onPress={() => router.push('/(app)/vehicles')} />
            <StatisticCard label={t('dashboard.runningTrips')} value={countText(tripCount, unavailable)} onPress={() => router.push('/(app)/trips')} />
          </View>
          <View style={{ flexDirection: 'row', gap: layout.stackGap }}>
            <StatisticCard label={t('dashboard.recognisedIncome')} value={unavailable} note={t('dashboard.figureUnavailable')} />
            <StatisticCard label={t('dashboard.preliminary')} value={unavailable} note={t('dashboard.notFinal')} />
          </View>
        </>
      ) : null}

      {verifier ? (
        <>
          <FinancialSummaryCard
            artwork={false}
            label={t('dashboard.toVerify')}
            value={typeof toVerify.data?.total === 'number' ? String(toVerify.data.total) : unavailable}
            note={toVerify.isError ? t('dashboard.figureUnavailable') : undefined}
          />
          {(toVerify.data?.items.length ?? 0) > 0 ? (
            <ListGroup>
              {(toVerify.data?.items ?? []).slice(0, 5).map((item) => (
                <TripRow key={textOf(item, 'id')} trip={item} role={role} onPress={() => router.push(`/(app)/trips/${textOf(item, 'id')}`)} />
              ))}
            </ListGroup>
          ) : null}
        </>
      ) : null}

      {quick.length > 0 ? (
        <>
          <SectionHeader title={t('dashboard.modules')} />
          <TileGrid
            tiles={quick.map((item) => ({ key: item.id, label: t(entryActionLabelKey[item.id]), image: entryActionArtwork[item.id], onPress: () => router.push(item.href) }))}
          />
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
      <View style={{ marginBottom: space.xs }}>
        <TileGrid tiles={modules.map((item) => ({ key: item.id, label: t(`modules.${item.id}`), icon: item.icon, onPress: () => router.push(item.href) }))} />
      </View>

      {owner ? (
        <ListGroup>
          <ListItem
            icon="subscription"
            title={t('dashboard.plan')}
            subtitle={subscription.data?.status ? valueLabel(t, subscription.data.status) : subscription.data === null ? t('saas.noSubscriptionTitle') : t('dashboard.figureUnavailable')}
            onPress={() => router.push('/subscription')}
          />
        </ListGroup>
      ) : null}
    </AppScreen>
  );
}

function countText(value: number | null, fallback: string): string {
  return value === null ? fallback : String(value);
}
