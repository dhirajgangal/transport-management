import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import type { KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadRows, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { ExportButtons } from '@/features/accounting/ExportButtons';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { categoryName } from '@/features/shared/categoryName';
import { valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;
type Filter = 'vehicle' | 'driver' | 'group';

export const REPORTS: Record<string, { icon: KitIconName; filters: Filter[]; asOf?: boolean; search?: boolean; capital?: boolean }> = {
  profit_loss: { icon: 'profit', filters: [], search: true },
  trips: { icon: 'route', filters: ['vehicle', 'driver'], search: true },
  vehicles: { icon: 'vehicles', filters: ['vehicle'], search: true },
  groups: { icon: 'truck', filters: ['group'] },
  annual: { icon: 'trip', filters: [] },
  diesel: { icon: 'diesel', filters: ['vehicle', 'driver'], search: true },
  expenses: { icon: 'expense', filters: ['vehicle', 'driver'], search: true },
  driver_pay: { icon: 'driver', filters: ['driver'], search: true },
  cash_flow: { icon: 'wallet', filters: [] },
  trial_balance: { icon: 'reports', filters: [] },
  balance_sheet: { icon: 'capital', filters: [], asOf: true },
  partners: { icon: 'partner', filters: [], asOf: true, search: true, capital: true },
  investments: { icon: 'capital', filters: ['vehicle'], asOf: true, search: true, capital: true },
  profit_sharing: { icon: 'remuneration', filters: [], asOf: true, search: true, capital: true },
};

const useReportAccess = () => {
  const scope = useTenantScope();
  return { ...scope, allowed: scope.authenticated && hasPermission(scope.permissions, 'reports.profit.read', 'reports.read', 'accounting.read') };
};

export function ReportsHub() {
  const { t } = useTranslation();
  const router = useRouter();
  const { allowed, permissions } = useReportAccess();
  const header = { title: t('rep.title'), fallback: '/(app)/accounts' as const, icon: 'analytics' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  return (
    <AppScreen art="reports" scroll header={header}>
      <InfoNote text={t('rep.hubNote')} />
      <ListGroup>
        {Object.entries(REPORTS).filter(([, report]) => !report.capital || hasPermission(permissions, 'capital.read', 'capital.manage')).map(([type, report]) => (
          <ListItem key={type} icon={report.icon} title={t(`rep.type.${type}`)} onPress={() => router.push(`/(app)/accounts/report/${type}` as '/(app)/accounts')} />
        ))}
        {hasPermission(permissions, 'accounting.manage', 'periods.manage') ? <ListItem icon="trip" title={t('rep.closing')} onPress={() => router.push('/(app)/accounts/closing' as '/(app)/accounts')} /> : null}
        {hasPermission(permissions, 'capital.read', 'capital.manage') ? <ListItem icon="partner" title={t('rep.capital')} onPress={() => router.push('/(app)/accounts/capital' as '/(app)/accounts')} /> : null}
      </ListGroup>
    </AppScreen>
  );
}

/** Horizontal bars. The figure is the server's text; only the bar length is worked out here. */
function Bars({ items }: { items: { label: string; value: string }[] }) {
  const { colors } = useTheme();
  const largest = Math.max(...items.map((item) => Math.abs(Number(item.value))), 0);
  if (largest === 0) return null;
  return (
    <AppCard style={{ gap: space.md }}>
      {items.map((item) => {
        const negative = item.value.startsWith('-');
        return (
          <View key={item.label} accessible style={{ gap: space.xs }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
              <AppText variant="caption" style={{ flex: 1 }}>{item.label}</AppText>
              <AppText variant="caption" tabular>{formatInr(item.value)}</AppText>
            </View>
            <View style={{ height: 6, borderRadius: 3, width: `${Math.max(2, (Math.abs(Number(item.value)) / largest) * 100)}%`, backgroundColor: negative ? colors.error : colors.primary }} />
          </View>
        );
      })}
    </AppCard>
  );
}

export function ReportScreen({ type }: { type: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, permissions, allowed: reports } = useReportAccess();
  const report = REPORTS[type];
  const allowed = reports && (!report?.capital || hasPermission(permissions, 'capital.read', 'capital.manage'));
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [search, setSearch] = useState('');
  const [chosen, setChosen] = useState<Record<Filter, string>>({ vehicle: '', driver: '', group: '' });
  const keys: Record<Filter, string> = { vehicle: 'vehicle_id', driver: 'driver_id', group: 'vehicle_group_id' };
  const filters = Object.fromEntries([
    ...(report?.filters ?? []).filter((name) => chosen[name]).map((name) => [keys[name], chosen[name]]),
    ...(search.trim() ? [['q', search.trim()]] : []),
  ]) as Record<string, string>;
  const query = new URLSearchParams({ ...(from ? { from_date: from } : {}), ...(to ? { to_date: to } : {}), ...filters }).toString();
  const options = useQuery({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'), enabled: allowed && (report?.filters.length ?? 0) > 0, retry: false, queryFn: ({ signal }) => loadDropdowns(signal) });
  const groups = useQuery({ queryKey: tenantKey({ userId, companyId }, 'accounting-list', 'vehicle-groups'), enabled: allowed && (report?.filters.includes('group') ?? false), retry: false, queryFn: ({ signal }) => loadRows('/vehicle-groups', 'vehicle_groups', signal) });
  const pages = useInfiniteQuery({
    queryKey: tenantKey({ userId, companyId }, 'report', type, query),
    enabled: allowed && report !== undefined,
    retry: false,
    initialPageParam: 1,
    queryFn: async ({ pageParam, signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/reports/tables/${type}?${query}${query ? '&' : ''}page=${pageParam}`, signal });
      return recordOf(response.data.report) ?? {};
    },
    getNextPageParam: (last, all) => (last.has_more === true ? all.length + 1 : undefined),
  });
  const header = { title: t(`rep.type.${type}`), fallback: '/(app)/accounts/reports' as '/(app)/accounts', icon: report?.icon ?? ('reports' as const) };
  if (!allowed || !report) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;

  const first = pages.data?.pages[0];
  const list = (value: unknown) => (Array.isArray(value) ? value : []).map(recordOf).filter((row): row is Row => row !== null);
  const columns = list(first?.columns);
  const rows = (pages.data?.pages ?? []).flatMap((page) => list(page.rows));
  const show = (key: string, kind: string, value: string) => {
    if (value === '') return '';
    if (kind === 'money') return formatInr(value);
    if (kind === 'date') return readableDate(value, locale);
    if (kind === 'code') return t(`rep.code.${value}`, { defaultValue: valueLabel(t, value) });
    return key === 'category' ? categoryName(t, value) : value;
  };
  const title = columns.find((column) => column.key !== 'date' && column.kind === 'text' && column.key !== 'code') ?? columns[0];
  const names = (key: 'vehicles' | 'drivers') => (options.data?.[key] ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const choices: Record<Filter, { id: string; label: string }[]> = {
    vehicle: names('vehicles'),
    driver: names('drivers'),
    group: (groups.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') })),
  };
  const period = first ? [textOf(first, 'from_date'), textOf(first, 'to_date')].filter(Boolean).map((date) => readableDate(date, locale)).join(' – ') : '';

  return (
    <AppScreen scroll header={{ ...header, subtitle: period || undefined }}>
      <AppCard style={{ gap: space.md }}>
        {report.asOf ? null : <DateField label={t('accounts.fromDate')} value={from} onChange={setFrom} />}
        <DateField label={report.asOf ? t('ledger.asOf') : t('accounts.toDate')} value={to} onChange={setTo} />
        {report.filters.map((name) => (
          <SelectInput key={name} searchable clearable label={t(`rep.filter.${name}`)} value={chosen[name]} options={choices[name]} onChange={(id) => setChosen((current) => ({ ...current, [name]: id }))} />
        ))}
        {report.search ? <AppInput label={t('ledger.search')} value={search} onChangeText={setSearch} /> : null}
      </AppCard>
      {pages.isLoading ? <SkeletonLoader rows={4} /> : null}
      {pages.isError ? <ErrorState onRetry={() => { void pages.refetch(); }} /> : null}
      {first ? (
        <>
          <StatusBadge label={t('rep.draft')} tone="warning" />
          <AppCard variant="premium">
            <FactRows facts={list(first.summary).map((item) => ({ label: t(`rep.col.${textOf(item, 'key')}`), value: show(textOf(item, 'key'), textOf(item, 'kind'), textOf(item, 'value')) }))} />
          </AppCard>
          {(Array.isArray(first.notes) ? first.notes as string[] : []).map((note) => <AppText key={note} variant="caption" muted>{t(`rep.notes.${note}`)}</AppText>)}
          <Bars items={list(first.chart).map((item) => ({ label: t(`rep.col.${textOf(item, 'label')}`, { defaultValue: categoryName(t, textOf(item, 'label')) }), value: textOf(item, 'value') }))} />
          <ExportButtons type={`table_${type}`} from={from} to={to} filters={filters} />
          <SectionHeader title={t('rep.detail', { count: Number(first.total_rows ?? 0) })} />
          {rows.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
          {rows.map((row, index) => (
            <AppCard key={index} style={{ gap: space.sm }}>
              <AppText weight="semibold">{show(textOf(title ?? {}, 'key'), textOf(title ?? {}, 'kind'), textOf(row, textOf(title ?? {}, 'key'))) || categoryName(t, textOf(row, 'category')) || '—'}</AppText>
              <FactRows facts={columns.filter((column) => column !== title).map((column) => ({ label: t(`rep.col.${textOf(column, 'key')}`), value: show(textOf(column, 'key'), textOf(column, 'kind'), textOf(row, textOf(column, 'key'))) }))} />
            </AppCard>
          ))}
          {pages.hasNextPage ? <AppButton label={t('ledger.more')} variant="secondary" loading={pages.isFetchingNextPage} onPress={() => { void pages.fetchNextPage(); }} /> : null}
        </>
      ) : null}
    </AppScreen>
  );
}

/** The figures saved by the last calculation. They are a draft and nothing is posted from them. */
function PreviewFigures({ preview }: { preview: Row | null }) {
  const { t } = useTranslation();
  const company = recordOf(preview?.company_profit);
  if (!company) return <AppText muted>{t('rep.noPreview')}</AppText>;
  const vehicles = recordOf(company.vehicle_totals) ?? {};
  const loose = recordOf(company.unallocated_company) ?? {};
  const books = recordOf(company.consolidated) ?? {};
  const trial = recordOf(preview?.trial_balance) ?? {};
  const cash = recordOf(preview?.cash_flow) ?? {};
  const money = (label: string, value: string) => ({ label, value: value ? formatInr(value) : '—' });
  return (
    <>
      <SectionHeader title={t('rep.preview')} />
      <AppCard variant="premium">
        <FactRows facts={[
          money(t('rep.vehicleResult'), textOf(vehicles, 'accounting_profit_or_loss')),
          money(t('rep.col.unallocated_income'), textOf(loose, 'recognized_income')),
          money(t('rep.col.unallocated_expense'), textOf(loose, 'recognized_expenses')),
          money(t('rep.col.income'), textOf(books, 'posted_income')),
          money(t('rep.col.expense'), textOf(books, 'posted_expenses')),
          money(t('rep.col.company_profit'), textOf(books, 'posted_accounting_profit_or_loss')),
          money(t('rep.col.net_movement'), textOf(cash, 'net_cash_and_bank_movement')),
          money(t('rep.col.debit'), textOf(trial, 'total_debit')),
          money(t('rep.col.credit'), textOf(trial, 'total_credit')),
          { label: t('rep.col.balanced'), value: t(trial.balanced === true ? 'rep.code.yes' : 'rep.code.no') },
        ]} />
      </AppCard>
    </>
  );
}

const STEPS = ['validate', 'calculate', 'review'] as const;

/** Monthly closing review. Finalizing is blocked by policy and is not offered. */
export function ClosingScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && hasPermission(permissions, 'accounting.manage', 'periods.manage');
  const [month, setMonth] = useState(() => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date()).slice(0, 7));
  const [current, setCurrent] = useState<Row | null>(null);
  const closings = useQuery({ queryKey: tenantKey({ userId, companyId }, 'monthly-closings'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/monthly-closings', 'monthly_closings', signal) });
  // Each step recalculates a draft; none posts a journal, so a repeat is harmless.
  const run = useMutation({
    mutationFn: async (request: { method: 'GET' | 'POST'; path: string; body?: Row }) => recordOf((await api.request<Row>(request)).data.monthly_closing),
    onSuccess: (closing) => {
      setCurrent(closing);
      void closings.refetch();
    },
  });
  const header = { title: t('rep.closing'), fallback: '/(app)/accounts' as const, icon: 'trip' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const checks = (Array.isArray(current?.checks) ? current.checks : []).map(recordOf).filter((row): row is Row => row !== null);
  const status = textOf(current ?? {}, 'status');
  return (
    <AppScreen scroll header={header}>
      <InfoNote text={t('rep.finalBlocked')} />
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('rep.month')} value={month} onChangeText={setMonth} keyboardType="numbers-and-punctuation" />
        <AppButton label={t('rep.openReview')} loading={run.isPending} disabled={!/^\d{4}-(0[1-9]|1[0-2])$/.test(month)} onPress={() => run.mutate({ method: 'POST', path: '/monthly-closings', body: { period_code: month } })} />
      </AppCard>
      {run.error ? <AppText accessibilityLiveRegion="polite">{readClassified(run.error)?.message ?? t('rep.failed')}</AppText> : null}
      {current ? (
        <>
          <SectionHeader title={textOf(current, 'period_code')} />
          <StatusBadge label={t(`rep.code.${status}`, { defaultValue: valueLabel(t, status) })} tone={current.has_blocking_issues ? 'warning' : 'neutral'} />
          <View style={{ gap: space.sm }}>
            {STEPS.map((step) => (
              <AppButton key={step} variant="secondary" label={t(`rep.step.${step}`)} disabled={run.isPending} onPress={() => run.mutate({ method: 'POST', path: `/monthly-closings/${String(current.id)}/${step}`, body: {} })} />
            ))}
          </View>
          <PreviewFigures preview={recordOf(current.preview_payload)} />
          <SectionHeader title={t('rep.checks')} />
          {checks.map((check) => (
            <AppCard key={textOf(check, 'check_code')} style={{ gap: space.xs }}>
              <StatusBadge label={t(`rep.code.${textOf(check, 'severity')}`, { defaultValue: textOf(check, 'severity') })} tone={textOf(check, 'severity') === 'blocker' ? 'error' : 'neutral'} />
              <AppText>{t(`rep.check.${textOf(check, 'check_code')}`, { defaultValue: textOf(check, 'message') })}</AppText>
            </AppCard>
          ))}
        </>
      ) : null}
      <SectionHeader title={t('rep.earlier')} />
      {closings.data?.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {closings.data && closings.data.length > 0 ? (
        <ListGroup>
          {closings.data.map((row) => (
            <ListItem key={String(row.id)} icon="trip" title={textOf(row, 'period_code')} subtitle={t(`rep.code.${textOf(row, 'status')}`, { defaultValue: valueLabel(t, textOf(row, 'status')) })} onPress={() => run.mutate({ method: 'GET', path: `/monthly-closings/${String(row.id)}` })} />
          ))}
        </ListGroup>
      ) : null}
    </AppScreen>
  );
}
