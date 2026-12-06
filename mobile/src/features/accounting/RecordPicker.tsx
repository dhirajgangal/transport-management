import { tripRoute } from '@/features/operations/tripPresentation';
import { View } from 'react-native';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { SelectInput, type SelectOption } from '@/components/SelectInput';
import { collectionOf } from '@/features/masters/contract';
import { stripDriverTree, textOf } from '@/features/operations/contract';
import { valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { formatBusinessDate, formatInr } from '@/utils/money';
import { layout } from '@/theme/tokens';

type Row = Record<string, unknown>;

/** The trip list has no server search, so at most this many pages are loaded and searched here. */
const TRIP_PAGES = 5;

export type RecordSource = 'trip' | 'load' | 'loan' | 'facility' | 'receivable' | 'payable' | 'compensation' | 'staged';

const NEEDS_PARENT: RecordSource[] = ['load', 'receivable', 'payable', 'compensation'];

type Format = { t: TFunction; date: (value: string) => string; vehicle: (id: unknown) => string };

const join = (...parts: string[]) => parts.filter(Boolean).join(' · ');
const open = (row: Row) => Number(textOf(row, 'outstanding_amount')) > 0;

const SOURCES: Record<RecordSource, {
  path: (parentId: string) => string;
  key: string;
  label: (row: Row, format: Format) => string;
  keep?: (row: Row) => boolean;
}> = {
  trip: {
    path: () => '/trips?per_page=100', key: 'trips',
    label: (row, f) => join(tripRoute(row), textOf(row, 'trip_number'), f.date(textOf(row, 'planned_start_date')), valueLabel(f.t, textOf(row, 'status'))),
  },
  load: {
    path: (id) => `/trips/${id}`, key: 'loads',
    label: (row, f) => join(f.t('accounts.loadNumber', { number: textOf(row, 'sequence') }), textOf(row, 'party_name_snapshot'), textOf(row, 'material_name_snapshot')),
  },
  loan: {
    path: () => '/accounting/vehicle-loans', key: 'vehicle_loans',
    label: (row, f) => join(textOf(row, 'lender_name'), f.vehicle(row.vehicle_id), `${f.t('accounts.outstandingShort')} ${formatInr(textOf(row, 'outstanding_principal'))}`),
  },
  facility: {
    path: () => '/accounting/cash-credit-facilities', key: 'cash_credit_facilities',
    label: (row, f) => join(textOf(row, 'name'), textOf(row, 'lender_name'), `${f.t('accounts.outstandingShort')} ${formatInr(textOf(row, 'outstanding_utilized'))}`),
  },
  receivable: {
    path: (id) => `/accounting/parties/${id}/receivables`, key: 'receivables', keep: open,
    label: (row, f) => join(textOf(row, 'trip_number'), f.date(textOf(row, 'accounting_date')), textOf(row, 'due_date') ? f.t('ledger.dueOn', { date: f.date(textOf(row, 'due_date')) }) : '', `${f.t('accounts.outstandingShort')} ${formatInr(textOf(row, 'outstanding_amount'))}`),
  },
  payable: {
    path: (id) => `/accounting/fuel-pumps/${id}/payables`, key: 'payables', keep: (row) => open(row) && Boolean(row.affects_payable),
    label: (row, f) => join(valueLabel(f.t, textOf(row, 'payable_type')), f.date(textOf(row, 'accounting_date')), `${f.t('accounts.outstandingShort')} ${formatInr(textOf(row, 'outstanding_amount'))}`),
  },
  compensation: {
    path: (id) => `/trips/${id}/compensation-entries`, key: 'compensation_entries',
    label: (row, f) => join(`${textOf(row, 'days')} × ${formatInr(textOf(row, 'rate_snapshot'))}`, formatInr(textOf(row, 'amount')), valueLabel(f.t, textOf(row, 'status'))),
  },
  staged: {
    path: () => '/accounting/fastag/reconciliation', key: 'staged_transactions',
    label: (row, f) => join(f.date(textOf(row, 'transaction_at')), textOf(row, 'plaza_name'), formatInr(textOf(row, 'amount')), valueLabel(f.t, textOf(row, 'reconciliation_status'))),
  },
};

/** Chooses a record by name. The value stays the id the API takes; the user never types one. */
export function RecordPicker({
  source,
  label,
  value,
  onChange,
  parentId = '',
  vehicles,
  clearable = true,
  required,
}: {
  required?: boolean;
  source: RecordSource;
  label: string;
  value: string;
  /** `name` is the chosen row's text, for a confirmation. */
  onChange: (id: string, name: string) => void;
  parentId?: string;
  vehicles?: { id: number; label: string }[];
  clearable?: boolean;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, authenticated } = useTenantScope();
  const waiting = NEEDS_PARENT.includes(source) && parentId === '';
  const config = SOURCES[source];
  const query = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-list', 'picker', source, parentId),
    enabled: authenticated && !waiting,
    retry: false,
    queryFn: async ({ signal }) => {
      const rows: Row[] = [];
      let page = 1;
      let last = 1;
      do {
        const path = source === 'trip' ? `${config.path(parentId)}&page=${page}` : config.path(parentId);
        const response = await api.request<Row>({ method: 'GET', path, signal });
        // The same driver filter the trip screens apply, on top of the server's own.
        rows.push(...collectionOf(response.data, config.key).map((row) => stripDriverTree(row, role ?? '') as Row));
        last = source === 'trip' ? Number(response.meta?.last_page ?? 1) : 1;
        page += 1;
      } while (page <= Math.min(last, TRIP_PAGES));
      return { rows, truncated: last > TRIP_PAGES };
    },
  });
  const format: Format = {
    t,
    date: (text) => (text ? formatBusinessDate(text.slice(0, 10), locale) : ''),
    vehicle: (id) => vehicles?.find((item) => item.id === id)?.label ?? '',
  };
  const options: SelectOption[] = (query.data?.rows ?? [])
    .filter(config.keep ?? (() => true))
    .map((row) => ({ id: String(row.id), label: config.label(row, format) }));
  return (
    <View style={{ gap: layout.labelGap }}>
      <SelectInput
        required={required}
        searchable
        clearable={clearable}
        label={label}
        value={value}
        options={options}
        onChange={(id) => onChange(id, options.find((option) => option.id === id)?.label ?? '')}
        emptyText={waiting ? t('accounts.pickerChooseFirst') : query.isLoading ? t('common.loading') : undefined}
      />
      {query.isError ? (
        <>
          <AppText variant="caption" style={{ color: colors.error }}>{t('accounts.pickerFailed')}</AppText>
          <AppButton label={t('common.retry')} variant="secondary" onPress={() => { void query.refetch(); }} />
        </>
      ) : null}
      {query.data?.truncated ? <AppText variant="caption" muted>{t('accounts.pickerRecent')}</AppText> : null}
    </View>
  );
}
