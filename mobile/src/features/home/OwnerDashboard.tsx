import { useState } from 'react';
import { RefreshControl } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';

import { isFeatureRefusal } from '@/api/errors';
import { REPORT_READS } from '@/features/subscription/features';
import { useFeatures } from '@/features/subscription/useFeatures';
import { getSubscriptionCurrent } from '@/api/auth';
import { api } from '@/api/runtime';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { Appear } from '@/components/Motion';
import { StatisticCard, useCountUp } from '@/components/StatisticCard';
import { loadObject } from '@/features/accounting/accountingApi';
import { canReadAccounting, reportOutstanding } from '@/features/accounting/contract';
import { valueLabel } from '@/features/shared/labels';
import { loadOperations } from '@/features/home/dashboardData';
import { DriverHome } from '@/features/home/DriverHome';
import { MoneySection } from '@/features/home/MoneySection';
import { PendingSection } from '@/features/home/PendingSection';
import { TripStatusChart } from '@/features/home/TripStatusChart';
import { useRefreshOnFocus } from '@/features/home/useRefreshOnFocus';
import { entryActionArtwork, entryActionLabelKey } from '@/features/home/entryActions';
import { TileGrid } from '@/features/home/QuickActions';
import { readPageMeta } from '@/features/masters/contract';
import { canManageTrips, canReadTrips, textOf } from '@/features/operations/contract';
import { loadRecentTrips, loadTrips } from '@/features/operations/operationsApi';
import { TripRow } from '@/features/operations/TripRow';
import { quickActionsFor } from '@/navigation/shell';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout } from '@/theme/tokens';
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
  const features = useFeatures();
  const owner = role === 'owner';
  const [more, setMore] = useState(false);
  const client = useQueryClient();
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
  const drivers = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-driver-count'),
    enabled: authenticated && owner,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/drivers?per_page=1', signal });
      return readPageMeta(response.meta).total;
    },
    retry: false,
  });
  const operations = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-operations'),
    enabled: authenticated && canReadTrips(permissions),
    queryFn: ({ signal }) => loadOperations(signal),
    retry: false,
  });
  // Staff who run trips work from the ones on the road; everyone else sees the latest trips.
  const dispatcher = authenticated && role === 'office_staff' && canManageTrips(permissions);
  const onRoad = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-on-road', role),
    enabled: dispatcher,
    queryFn: ({ signal }) => loadTrips({ page: 1, status: 'in_progress', role }, signal),
    retry: false,
  });
  const recent = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'home-recent', role),
    enabled: authenticated && !dispatcher,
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
  // Asked only when the plan includes them; a cached figure is not shown once it is taken away.
  const mayReceivables = features.has(...REPORT_READS.receivables);
  const mayPayables = features.has(...REPORT_READS.payables);
  const money = authenticated && owner && canReadAccounting(permissions) && features.ready;
  const receivables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-receivables'),
    enabled: money && mayReceivables,
    queryFn: async ({ signal }) => {
      const data = await loadObject('/accounting/reports/receivables', signal);
      const report = data.receivables_report;
      return reportOutstanding(report && typeof report === 'object' ? report as Record<string, unknown> : null);
    },
    retry: false,
  });
  const payables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard', 'payables'),
    enabled: money && mayPayables,
    queryFn: async ({ signal }) => {
      const report = (await loadObject('/accounting/reports/payables', signal)).payables_report;
      return reportOutstanding(report && typeof report === 'object' ? report as Record<string, unknown> : null);
    },
    retry: false,
  });
  const refreshing = vehicles.isRefetching || drivers.isRefetching || operations.isRefetching || subscription.isRefetching || recent.isRefetching || receivables.isRefetching || toVerify.isRefetching || onRoad.isRefetching;
  const unavailable = t('dashboard.unavailableValue');
  const accountingAllowed = canReadAccounting(permissions);
  const status = operations.isError ? undefined : operations.data?.trips_by_status;
  const vehicleCount = useCountUp(vehicles.isError ? null : vehicles.data);
  const driverCount = useCountUp(drivers.isError ? null : drivers.data);
  const runningCount = useCountUp(status?.in_progress);
  const receivablesLocked = accountingAllowed && (!mayReceivables || isFeatureRefusal(receivables.error));
  const payablesLocked = !mayPayables || isFeatureRefusal(payables.error);
  const outstandingKnown = accountingAllowed && !receivablesLocked && receivables.isSuccess;
  const quick = quickActionsFor(permissions).filter((action) => features.allows(action.href));
  const trips = (dispatcher ? onRoad.data?.items : recent.data?.items) ?? [];
  const list = dispatcher ? onRoad : recent;
  const moneyFailed = accountingAllowed && ((!receivablesLocked && receivables.isError) || (!payablesLocked && payables.isError));
  const figuresFailed = operations.isError || (owner && (vehicles.isError || drivers.isError || moneyFailed));

  // `refetch` ignores `enabled`, so only the queries this role may run are repeated.
  const refresh = () => {
    void list.refetch();
    if (canReadTrips(permissions)) { void operations.refetch(); }
    if (owner) { void vehicles.refetch(); void drivers.refetch(); void subscription.refetch(); }
    if (owner && accountingAllowed && mayReceivables) { void receivables.refetch(); }
    if (owner && accountingAllowed && mayPayables) { void payables.refetch(); }
    if (verifier) { void toVerify.refetch(); }
    // The money and pending blocks own their reads.
    void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'dashboard') });
    void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'payment-accounts') });
  };
  useRefreshOnFocus(refresh);

  const quickEntry = quick.length > 0 ? (
    <>
      <SectionHeader title={t('dashboard.modules')} />
      <TileGrid
        tiles={quick.map((item) => ({ key: item.id, label: t(entryActionLabelKey[item.id]), art: entryActionArtwork[item.id], onPress: () => router.push(item.href) }))}
      />
    </>
  ) : null;
  const todayRow = (
    <Appear index={2} style={{ flexDirection: 'row', gap: layout.stackGap }}>
      <StatisticCard art="diesel" label={t('dash.dieselToday')} value={countText(operations.data?.diesel_entries_today ?? null, unavailable)} onPress={() => router.push('/(app)/diesel')} />
      <StatisticCard art="expense" label={t('dash.expensesToday')} value={countText(operations.data?.trip_expenses_today ?? null, unavailable)} onPress={() => router.push('/(app)/expenses')} />
    </Appear>
  );
  const openStatus = (value: string) => router.push(`/(app)/trips?status=${value}` as Parameters<typeof router.push>[0]);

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
      refreshControl={<RefreshControl {...refreshColors} refreshing={refreshing} onRefresh={refresh} />}
    >
      {figuresFailed ? <ErrorState onRetry={refresh} /> : null}

      {owner ? (
        <>
          {quickEntry}
          <AnimatedPressable
            scale="card"
            disabled={!accountingAllowed}
            accessibilityLabel={`${t('dashboard.outstanding')} ${outstandingKnown ? formatInr(receivables.data ?? null) : t(receivablesLocked ? 'dash.notInPlan' : 'dashboard.figureUnavailable')}`}
            onPress={() => router.push(receivablesLocked ? '/subscription' : '/(app)/accounts')}
          >
            <FinancialSummaryCard
              scene={active?.role === 'owner' ? 'homeOwner' : 'homeStaff'}
              label={t('dashboard.outstanding')}
              value={outstandingKnown ? formatInr(receivables.data ?? null) : unavailable}
              note={outstandingKnown ? t('accounts.recognisedOnly') : t(receivablesLocked ? 'dash.notInPlan' : 'dashboard.figureUnavailable')}
            />
          </AnimatedPressable>
          {accountingAllowed ? (
            <ListGroup>
              <ListItem
                art="diesel"
                title={t('dash.payables')}
                subtitle={payablesLocked ? t('dash.notInPlan') : undefined}
                right={<AppText weight="semibold" tabular>{!payablesLocked && payables.isSuccess && payables.data ? formatInr(payables.data) : unavailable}</AppText>}
                onPress={() => router.push((payablesLocked ? '/subscription' : '/(app)/accounts/outstanding?side=payable') as Parameters<typeof router.push>[0])}
              />
            </ListGroup>
          ) : null}
          <Appear index={1} style={{ flexDirection: 'row', gap: layout.stackGap }}>
            <StatisticCard art="route" label={t('dashboard.runningTrips')} value={countText(runningCount, unavailable)} onPress={() => openStatus('in_progress')} />
            <StatisticCard art="trip" label={t('dash.completed')} value={countText(status?.completed ?? null, unavailable)} note={t('dash.notVerified')} onPress={() => openStatus('completed')} />
          </Appear>
          <PendingSection operations={operations.data} showCompleted />
        </>
      ) : (
        <>
          {quickEntry}
          <SectionHeader title={t('dash.today')} />
          <Appear index={1} style={{ flexDirection: 'row', gap: layout.stackGap }}>
            <StatisticCard art="route" label={t('dashboard.runningTrips')} value={countText(runningCount, unavailable)} onPress={() => openStatus('in_progress')} />
            <StatisticCard art="trip" label={t('dash.assigned')} value={countText(status?.assigned ?? null, unavailable)} onPress={() => openStatus('assigned')} />
          </Appear>
          {todayRow}
          <PendingSection operations={operations.data} showCompleted={!verifier} />
        </>
      )}

      {verifier ? (
        <>
          <SectionHeader title={`${t('dashboard.toVerify')} (${typeof toVerify.data?.total === 'number' ? toVerify.data.total : unavailable})`} />
          {toVerify.isError ? <AppText variant="caption" muted>{t('dashboard.figureUnavailable')}</AppText> : null}
          {(toVerify.data?.items.length ?? 0) > 0 ? (
            <ListGroup>
              {(toVerify.data?.items ?? []).slice(0, 3).map((item) => (
                <TripRow key={textOf(item, 'id')} trip={item} role={role} onPress={() => router.push(`/(app)/trips/${textOf(item, 'id')}`)} />
              ))}
            </ListGroup>
          ) : null}
        </>
      ) : null}

      <SectionHeader title={t(dispatcher ? 'dash.onRoad' : 'dashboard.today')} action={{ label: t('dashboard.seeAll'), onPress: () => router.push('/(app)/trips') }} />
      {list.isLoading ? <SkeletonLoader rows={3} /> : null}
      {list.isError ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
      {list.isSuccess && trips.length === 0 ? <EmptyState scene="trips" plain icon="trip" title={t('ops.emptyTitle')} body={t(dispatcher ? 'dash.noneRunning' : 'dashboard.noWork')} /> : null}
      {trips.length > 0 ? (
        <ListGroup>
          {trips.slice(0, 3).map((item) => (
            <TripRow key={textOf(item, 'id')} trip={item} role={role} onPress={() => router.push(`/(app)/trips/${textOf(item, 'id')}`)} />
          ))}
        </ListGroup>
      ) : null}

      {owner ? (
        <>
          <AppButton label={t(more ? 'dash.lessFigures' : 'dash.moreFigures')} variant="secondary" onPress={() => setMore((open) => !open)} />
          {more ? (
            <>
              {accountingAllowed ? <MoneySection /> : null}
              <SectionHeader title={t('dash.fleet')} />
              <Appear index={1} style={{ flexDirection: 'row', gap: layout.stackGap }}>
                <StatisticCard art="vehicles" label={t('dashboard.totalVehicles')} value={countText(vehicleCount, unavailable)} onPress={() => router.push('/(app)/vehicles')} />
                <StatisticCard art="driver" label={t('dash.drivers')} value={countText(driverCount, unavailable)} onPress={() => router.push('/(app)/drivers')} />
              </Appear>
              <TripStatusChart counts={status} />
              <SectionHeader title={t('dash.today')} />
              {todayRow}
              <ListGroup>
                {operations.data?.diesel_amount_mtd ? (
                  <ListItem art="diesel" title={t('dash.dieselMonth')} right={<AppText weight="semibold" tabular>{formatInr(operations.data.diesel_amount_mtd)}</AppText>} onPress={() => router.push('/(app)/diesel')} />
                ) : null}
                {/* Recognition and distribution rules are not approved, so these stay without a figure. */}
                <ListItem icon="reports" title={t('dashboard.recognisedIncome')} subtitle={t('dashboard.figureUnavailable')} />
                <ListItem icon="reports" title={t('dashboard.preliminary')} subtitle={t('dashboard.notFinal')} />
                <ListItem
                  icon="subscription"
                  title={t('dashboard.plan')}
                  subtitle={subscription.data?.access_type === 'lifetime' ? t('freeAccess.lifetime') : subscription.data?.access_type === 'complimentary' ? t('freeAccess.complimentary') : subscription.data?.status ? valueLabel(t, subscription.data.status) : subscription.data === null ? t('saas.noSubscriptionTitle') : t('dashboard.figureUnavailable')}
                  onPress={() => router.push('/subscription')}
                />
              </ListGroup>
            </>
          ) : null}
        </>
      ) : null}
    </AppScreen>
  );
}

function countText(value: number | null, fallback: string): string {
  return value === null ? fallback : String(value);
}
