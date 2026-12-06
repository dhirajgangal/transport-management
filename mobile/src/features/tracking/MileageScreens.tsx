import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { loadDropdowns } from '@/features/masters/masterApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

type Totals = { total_distance_km?: string; total_fuel_consumed_litres?: string; total_fuel_purchased_litres?: string; weighted_km_per_litre?: string | null; weighted_estimated_km_per_litre?: string | null; snapshot_count?: number };

const canRead = (permissions: string[]) => ['reports.read', 'reports.profit.read', 'trips.manage', 'accounting.read'].some((p) => permissions.includes(p));

function useReport<T>(key: string[], path: string) {
  const { userId, companyId, authenticated, permissions } = useTenantScope();
  return useQuery({
    queryKey: tenantKey({ userId, companyId }, 'mileage', ...key),
    enabled: authenticated && canRead(permissions),
    queryFn: async ({ signal }) => (await api.request<T>({ method: 'GET', path, signal })).data,
    retry: false,
  });
}

function TotalsCard({ totals: given }: { totals: Totals | null | undefined }) {
  const { t } = useTranslation();
  // The server sends null when no completed trip qualifies.
  const totals: Totals = given ?? {};
  const kmpl = totals.weighted_km_per_litre ?? totals.weighted_estimated_km_per_litre;
  return (
    <AppCard>
      <FactRows facts={[
        { label: t('track.kmpl'), value: kmpl ? `${kmpl} km/L` : '—' },
        { label: t('track.distance'), value: `${totals.total_distance_km ?? '0'} km` },
        { label: t('track.fuel'), value: `${totals.total_fuel_consumed_litres ?? totals.total_fuel_purchased_litres ?? '0'} L` },
        { label: t('track.readings'), value: String(totals.snapshot_count ?? 0) },
      ]} />
    </AppCard>
  );
}

/** Fleet summary on one chosen basis, then vehicles and drivers. Actual and estimated are never added. */
export function MileageScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions } = useTenantScope();
  const [basis, setBasis] = useState('actual');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const range = `${from ? `&from=${from}` : ''}${to ? `&to=${to}` : ''}`;
  const fleet = useReport<{ fleet_mileage_report: { aggregate: Totals | null; vehicles_without_eligible_snapshots: number } }>(['fleet', basis, range], `/mileage-reports/fleet?basis=${basis}${range}`);
  const options = useQuery({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'), enabled: canRead(permissions), queryFn: ({ signal }) => loadDropdowns(signal), retry: false });
  const header = { title: t('track.mileage'), subtitle: t('track.mileageSubtitle'), icon: 'analytics' as const, fallback: '/(app)/tracking' as const };
  if (!canRead(permissions)) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const named = (key: string, field: string) => ((options.data as Record<string, Record<string, unknown>[]> | undefined)?.[key] ?? []).map((row) => ({ id: Number(row.id), label: String(row[field] ?? row.name ?? row.label ?? row.id) }));
  const report = fleet.data?.fleet_mileage_report;
  return (
    <AppScreen art="mileage" scroll header={header}>
      <FilterBar value={basis} onChange={setBasis} options={[{ id: 'actual', label: t('track.actual') }, { id: 'estimated', label: t('track.estimated') }]} />
      <DateField label={t('track.calculatedFrom')} value={from} onChange={setFrom} />
      <DateField label={t('track.calculatedTo')} value={to} onChange={setTo} />
      {fleet.isError ? <ErrorState onRetry={() => { void fleet.refetch(); }} /> : report ? (
        <>
          <TotalsCard totals={report.aggregate} />
          <InfoNote text={t('track.uncovered', { count: report.vehicles_without_eligible_snapshots })} />
        </>
      ) : <SkeletonLoader />}
      {permissions.includes('trips.manage') || permissions.includes('diesel.manage') ? (
        <ListGroup><ListItem icon="diesel" title={t('fuel.movementsTitle')} subtitle={t('fuel.movementsSubtitle')} onPress={() => router.push('/(app)/tracking/fuel-movements')} /></ListGroup>
      ) : null}
      <SectionHeader title={t('track.byVehicle')} />
      <ListGroup>{named('vehicles', 'registration_number').map((row) => <ListItem key={row.id} icon="truck" title={row.label} onPress={() => router.push(`/(app)/tracking/mileage/vehicle-${row.id}`)} />)}</ListGroup>
      <SectionHeader title={t('track.byDriver')} />
      <ListGroup>{named('drivers', 'name').map((row) => <ListItem key={row.id} icon="driver" title={row.label} onPress={() => router.push(`/(app)/tracking/mileage/driver-${row.id}`)} />)}</ListGroup>
      <InfoNote text={t('track.policyPending')} />
    </AppScreen>
  );
}

type VehicleReport = { actual: Totals; estimated: Totals; warnings?: { id: number; trip_id: number; observed_km_per_litre: string | null; threshold_km_per_litre: string | null }[] };

type TrendMonth = { period_code: string; actual: Totals };

/** Actual km/L for each month of the year. A month with no measured trip has no bar, not a zero one. */
function MileageTrend({ months }: { months: TrendMonth[] }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const values = months.map((month) => Number(month.actual.weighted_km_per_litre ?? 0));
  const top = Math.max(...values, 0);
  const name = (code: string) => new Intl.DateTimeFormat(`${locale}-IN`, { month: 'short', timeZone: 'UTC' }).format(new Date(`${code}-01T00:00:00Z`));
  return (
    <>
      <SectionHeader title={t('track.trend')} />
      {top === 0 ? <EmptyState scene="reports" plain icon="analytics" title={t('track.noTrend')} body={t('track.trendNote')} /> : (
        <AppCard style={{ gap: space.sm }}>
          {months.map((month, index) => {
            const value = values[index] ?? 0;
            const shown = value > 0 ? `${month.actual.weighted_km_per_litre} km/L` : '—';
            return (
              <View key={month.period_code} accessible accessibilityLabel={`${name(month.period_code)}: ${shown}`} style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm }}>
                <AppText variant="caption" style={{ width: 44 }}>{name(month.period_code)}</AppText>
                <View style={{ flex: 1 }}>
                  <View style={{ width: `${(value / top) * 100}%`, height: 10, borderRadius: 5, backgroundColor: colors.primary }} />
                </View>
                <AppText variant="caption" tabular style={{ width: 90, textAlign: 'right' }}>{shown}</AppText>
              </View>
            );
          })}
          <AppText variant="caption" muted>{t('track.trendNote')}</AppText>
        </AppCard>
      )}
    </>
  );
}

export function MileageDetailScreen({ kind, id }: { kind: 'vehicle' | 'driver'; id: string }) {
  return kind === 'driver' ? <DriverMileage id={id} /> : <VehicleMileage id={id} />;
}

function VehicleMileage({ id }: { id: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { permissions } = useTenantScope();
  // The last six calendar months, newest first.
  const months = Array.from({ length: 6 }, (_, back) => {
    const d = new Date();
    d.setDate(1);
    d.setMonth(d.getMonth() - back);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  });
  const [period, setPeriod] = useState('all');
  const thisYear = new Date().getFullYear();
  // 'y2026' is a whole year; '2026-11' one month.
  const year = period.startsWith('y') ? period.slice(1) : '';
  const report = useReport<{ vehicle_mileage_report?: VehicleReport; monthly_mileage_report?: VehicleReport; yearly_mileage_report?: VehicleReport & { months?: TrendMonth[] } }>(
    ['vehicle', id, period],
    period === 'all' ? `/vehicles/${id}/mileage-report?include_estimated=1` : year ? `/vehicles/${id}/mileage-report/yearly?year=${year}` : `/vehicles/${id}/mileage-report/monthly?period_code=${period}`,
  );
  const data = report.data?.vehicle_mileage_report ?? report.data?.monthly_mileage_report ?? report.data?.yearly_mileage_report;
  const trend = report.data?.yearly_mileage_report?.months;
  return (
    <AppScreen scroll header={{ title: t('track.vehicleMileage'), subtitle: t('track.mileageSubtitle'), icon: 'analytics', fallback: '/(app)/tracking/mileage' }}>
      {permissions.includes('trips.manage') || permissions.includes('diesel.manage') ? (
        <ListGroup><ListItem icon="analytics" title={t('fuel.settingsTitle')} onPress={() => router.push(`/(app)/tracking/vehicle-settings/${id}`)} /></ListGroup>
      ) : null}
      {period === 'all' ? null : <InfoNote text={t('track.periodNote')} />}
      <FilterBar value={period} onChange={setPeriod} options={[{ id: 'all', label: t('track.allTime') }, ...months.map((month) => ({ id: month, label: month }))]} />
      <FilterBar value={period} onChange={setPeriod} options={[0, 1, 2].map((back) => ({ id: `y${thisYear - back}`, label: t('track.yearLabel', { year: thisYear - back }) }))} />
      {report.isError ? <ErrorState onRetry={() => { void report.refetch(); }} /> : !data ? <SkeletonLoader /> : (
        <>
          <SectionHeader title={t('track.actual')} />
          <TotalsCard totals={data.actual} />
          <SectionHeader title={t('track.estimated')} />
          <TotalsCard totals={data.estimated} />
          {trend ? <MileageTrend months={trend} /> : null}
          <SectionHeader title={t('track.warnings')} />
          {(data.warnings ?? []).length === 0 ? <EmptyState scene="reports" plain icon="analytics" title={t('track.noWarnings')} body={t('track.policyPending')} /> : (
            <ListGroup>{data.warnings!.map((w) => <ListItem key={w.id} icon="route" title={t('sync.tripNumber', { id: w.trip_id })} subtitle={`${w.observed_km_per_litre ?? '—'} / ${w.threshold_km_per_litre ?? '—'} km/L`} />)}</ListGroup>
          )}
        </>
      )}
    </AppScreen>
  );
}

function DriverMileage({ id }: { id: string }) {
  const { t } = useTranslation();
  const report = useReport<{ driver_mileage_report: { actual: Totals } }>(['driver', id], `/drivers/${id}/mileage-report`);
  return (
    <AppScreen scroll header={{ title: t('track.driverMileage'), subtitle: t('track.mileageSubtitle'), icon: 'driver', fallback: '/(app)/tracking/mileage' }}>
      {report.isError ? <ErrorState onRetry={() => { void report.refetch(); }} /> : !report.data ? <SkeletonLoader /> : <TotalsCard totals={report.data.driver_mileage_report.actual} />}
      <InfoNote text={t('track.policyPending')} />
    </AppScreen>
  );
}
