import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { ExportButtons } from '@/features/accounting/ExportButtons';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { collectionOf } from '@/features/masters/contract';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { valueLabel } from '@/features/shared/labels';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { useSavedSubmission } from '@/features/shared/savedSubmission';
import { SubmissionPanel } from '@/features/shared/SubmissionPanel';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { formatInr } from '@/utils/money';
import { space } from '@/theme/tokens';

const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
const settled = (status: string) => status === 'paid';

/**
 * Salary history, monthly salary and trip pay for one driver. Without a driver id it is the signed-in
 * driver's own record, read only.
 */
export function DriverPayScreen({ driverId }: { driverId?: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const own = driverId === undefined;
  const allowed = authenticated && (own ? role === 'driver' : hasPermission(permissions, 'accounting.read'));
  const [action, setAction] = useState<SheetAction | null>(null);
  const [ledgerFilter, setLedgerFilter] = useState({ from: '', to: '', type: '' });
  const ledgerQuery = new URLSearchParams(Object.entries(ledgerFilter).filter(([, value]) => value !== '')).toString();
  const scope = `driver-pay.${driverId ?? 'mine'}`;
  const unconfirmed = useSavedSubmission(scope);
  const pay = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'driver-pay', driverId ?? 'mine', ledgerQuery),
    enabled: allowed,
    placeholderData: keepPreviousData,
    queryFn: async ({ signal }) => recordOf((await loadObject(`${own ? '/driver/compensation' : `/drivers/${driverId}/compensation`}${ledgerQuery ? `?${ledgerQuery}` : ''}`, signal)).driver_pay),
    retry: false,
  });
  const header = { title: t(own ? 'pay.mine' : 'pay.title'), fallback: '/(app)/more' as const, icon: 'wallet' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const data = pay.isError ? null : pay.data;
  const rows = (key: string) => (data ? collectionOf(data, key) : []);
  const type = textOf(data ?? {}, 'compensation_type');
  const salaried = type === 'salaried_driver';
  const maySalary = !own && hasPermission(permissions, 'driver_salary.manage', 'accounting.manage');
  const mayTrip = !own && hasPermission(permissions, 'driver_compensation.manage', 'accounting.manage');
  const day = (value: string) => readableDate(value, locale);
  const date = (key: string, label: string, initial = today()) => ({ key, label, type: 'date' as const, initial });
  const account = { key: 'payment_account_id', label: t('accounts.paymentAccount'), type: 'account' as const };
  const amount = (key: string, label: string, initial = '') => ({ key, label, type: 'amount' as const, initial });
  const refresh = async () => {
    for (const name of ['driver-pay', 'compensation-entries', 'accounting-list']) {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  return (
    <AppScreen art="driverLedger" scroll header={{ ...header, subtitle: textOf(data ?? {}, 'driver_name') || undefined }}>
      {pay.isLoading ? <SkeletonLoader rows={3} /> : null}
      {pay.isError ? <ErrorState onRetry={() => { void pay.refetch(); }} /> : null}
      {data ? (
        <>
          <InfoNote text={t(salaried ? 'ops.allowanceNote' : 'ops.wageNote')} />
          {unconfirmed ? <SubmissionPanel scope={scope} record={unconfirmed} onDone={refresh} /> : null}

          {salaried ? (
            <>
              <SectionHeader title={t('pay.history')} />
              {rows('salary_history').length === 0 ? <AppText muted>{t('pay.none')}</AppText> : null}
              {rows('salary_history').map((row) => (
                <AppCard key={String(row.id)}>
                  <FactRows facts={[
                    { label: t('pay.monthly'), value: formatInr(textOf(row, 'monthly_salary_amount')) },
                    { label: t('pay.from'), value: day(textOf(row, 'effective_from')) },
                    { label: t('pay.to'), value: textOf(row, 'effective_to') ? day(textOf(row, 'effective_to')) : t('pay.current') },
                  ]} />
                </AppCard>
              ))}
              {maySalary ? (
                <AppButton label={t('pay.addRate')} variant="secondary" onPress={() => setAction({
                  title: t('pay.addRate'), path: `/accounting/drivers/${driverId}/salary-history`, extra: { compensation_type: type },
                  fields: [amount('monthly_salary_amount', t('pay.monthly')), date('effective_from', t('pay.from'))],
                })} />
              ) : null}

              <SectionHeader title={t('pay.salaries')} />
              {rows('salary_records').length === 0 ? <AppText muted>{t('pay.none')}</AppText> : null}
              {rows('salary_records').map((row) => (
                <AppCard key={String(row.id)} style={{ gap: space.md }}>
                  <FactRows facts={[
                    { label: t('pay.month'), value: textOf(row, 'period_label') },
                    { label: t('pay.payable'), value: formatInr(textOf(row, 'payable_amount')) },
                    { label: t('pay.paid'), value: formatInr(textOf(row, 'paid_amount')) },
                    { label: t('pay.fromAdvance'), value: formatInr(textOf(row, 'advance_allocated_amount')) },
                    { label: t('pay.due'), value: formatInr(textOf(row, 'outstanding_amount')) },
                  ]} />
                  {maySalary && unconfirmed === null && /[1-9]/.test(textOf(row, 'outstanding_amount')) ? (
                    <AppButton label={t('pay.paySalary')} variant="secondary" onPress={() => setAction({
                      title: t('pay.paySalary'), saved: scope, path: `/accounting/driver-salary-records/${String(row.id)}/payments`, note: textOf(row, 'period_label'),
                      fields: [amount('amount', t('ops.amount'), textOf(row, 'outstanding_amount')), date('payment_date', t('ops.entryDate')), account],
                    })} />
                  ) : null}
                </AppCard>
              ))}
              {maySalary ? <AccrueSalary driverId={driverId!} onOpen={setAction} /> : null}
            </>
          ) : null}

          {salaried || rows('salary_advances').length > 0 ? (
            <SalaryAccount
              data={data}
              day={day}
              driverId={driverId}
              filter={ledgerFilter}
              onFilter={setLedgerFilter}
              mayGive={maySalary && unconfirmed === null}
              onGive={() => setAction({
                title: t('pay.giveAdvance'), saved: scope, path: `/accounting/drivers/${driverId}/salary-advances`, note: t('pay.advanceNote'),
                fields: [amount('amount', t('ops.amount')), date('advance_date', t('ops.entryDate')), account],
              })}
              onAllocate={(advance) => setAction({
                title: t('pay.allocate'), saved: scope, path: `/accounting/driver-salary-advances/${String(advance.id)}/allocate`, note: t('pay.allocateNote'),
                fields: [
                  { key: 'salary_record_id', label: t('pay.month'), type: 'choice', options: rows('salary_records').filter((row) => /[1-9]/.test(textOf(row, 'outstanding_amount'))).map((row) => ({ id: String(row.id), label: `${textOf(row, 'period_label')} · ${formatInr(textOf(row, 'outstanding_amount'))}` })) },
                  amount('amount', t('ops.amount'), textOf(advance, 'unallocated_amount')),
                  date('allocation_date', t('ops.entryDate')),
                ],
              })}
            />
          ) : null}

          <SectionHeader title={t('pay.tripPay')} />
          {rows('compensation_entries').length === 0 ? <AppText muted>{t('pay.none')}</AppText> : null}
          {rows('compensation_entries').map((row) => {
            const status = textOf(row, 'posting_status');
            return (
              <AppCard key={String(row.id)} style={{ gap: space.md }}>
                <FactRows facts={[
                  { label: t('accounts.pick.trip'), value: textOf(row, 'trip_number') },
                  { label: valueLabel(t, textOf(row, 'compensation_type')), value: `${textOf(row, 'days')} × ${formatInr(textOf(row, 'rate_snapshot'))}` },
                  { label: t('ops.amount'), value: formatInr(textOf(row, 'amount')) },
                  { label: t('pay.paid'), value: formatInr(textOf(row, 'paid_amount')) },
                ]} />
                {mayTrip && unconfirmed === null && !settled(status) ? (
                  <View style={{ gap: space.sm }}>
                    {status !== 'accrued' && status !== 'partially_paid' ? (
                      <AppButton label={t('accounts.accrue')} variant="secondary" onPress={() => setAction({
                        title: t('accounts.accrue'), path: `/accounting/driver-compensation-entries/${String(row.id)}/accrue`, note: formatInr(textOf(row, 'amount')),
                      })} />
                    ) : null}
                    <AppButton label={t('pay.payTrip')} variant="secondary" onPress={() => setAction({
                      title: t('pay.payTrip'), saved: scope, path: `/accounting/driver-compensation-entries/${String(row.id)}/payments`, note: t('pay.blankPaysAll'),
                      fields: [{ ...amount('amount', t('ops.amount')), optional: true }, date('payment_date', t('ops.entryDate')), account],
                    })} />
                  </View>
                ) : null}
              </AppCard>
            );
          })}
        </>
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={refresh} />
    </AppScreen>
  );
}

const lineLabel = { salary: 'pay.lineSalary', payment: 'pay.linePayment', advance: 'pay.lineAdvance' } as const;

/** The salary account on its own: what was earned, what was drawn, and the balance after each. */
type LedgerFilter = { from: string; to: string; type: string };

function SalaryAccount({ data, day, driverId, filter, onFilter, mayGive, onGive, onAllocate }: {
  driverId?: number;
  filter: LedgerFilter;
  onFilter: (next: LedgerFilter) => void;
  data: Record<string, unknown>;
  day: (value: string) => string;
  mayGive: boolean;
  onGive: () => void;
  onAllocate: (advance: Record<string, unknown>) => void;
}) {
  const { t } = useTranslation();
  const ledger = recordOf(data.salary_ledger) ?? {};
  const lines = collectionOf(ledger, 'lines');
  // Month rows are totals, not records: they carry no id, so collectionOf would drop them.
  const months = (Array.isArray(ledger.months) ? ledger.months : []) as Record<string, unknown>[];
  const hasOpenSalary = collectionOf(data, 'salary_records').some((row) => /[1-9]/.test(textOf(row, 'outstanding_amount')));
  const open = collectionOf(data, 'salary_advances').filter((row) => /[1-9]/.test(textOf(row, 'unallocated_amount')));
  return (
    <>
      <SectionHeader title={t('pay.account')} />
      <AppCard>
        <FactRows facts={[
          { label: t('pay.due'), value: formatInr(textOf(ledger, 'salary_outstanding')) },
          { label: t('pay.advanceOpen'), value: formatInr(textOf(ledger, 'advance_unallocated')) },
          { label: t('pay.balance'), value: formatInr(textOf(ledger, 'balance')) },
        ]} />
      </AppCard>
      {mayGive ? <AppButton label={t('pay.giveAdvance')} variant="secondary" onPress={onGive} /> : null}
      {mayGive && hasOpenSalary ? open.map((advance) => (
        <AppButton
          key={String(advance.id)}
          variant="secondary"
          label={`${t('pay.allocate')} ${formatInr(textOf(advance, 'unallocated_amount'))} · ${day(textOf(advance, 'advance_date'))}`}
          onPress={() => onAllocate(advance)}
        />
      )) : null}
      <AppCard style={{ gap: space.md }}>
        <DateField label={t('accounts.fromDate')} value={filter.from} onChange={(from) => onFilter({ ...filter, from })} clearable />
        <DateField label={t('accounts.toDate')} value={filter.to} onChange={(to) => onFilter({ ...filter, to })} clearable />
        <FilterBar value={filter.type} onChange={(type) => onFilter({ ...filter, type })} options={[
          { id: '', label: t('masters.all') },
          { id: 'salary', label: t('pay.lineSalary') },
          { id: 'withdrawal', label: t('pay.withdrawals') },
        ]} />
        {filter.from ? <FactRows facts={[{ label: t('ledger.broughtForward'), value: formatInr(textOf(ledger, 'opening_balance')) }]} /> : null}
      </AppCard>
      {driverId === undefined ? null : (
        <ExportButtons type="driver_ledger" id={driverId} from={filter.from} to={filter.to} filters={filter.type ? { type: filter.type } : undefined} />
      )}
      {months.map((month) => (
        <AppCard key={textOf(month, 'month')}>
          <FactRows facts={[
            { label: t('pay.month'), value: textOf(month, 'month') },
            { label: t('ledger.broughtForward'), value: formatInr(textOf(month, 'opening')) },
            { label: t('pay.earned'), value: formatInr(textOf(month, 'earned')) },
            { label: t('pay.drawn'), value: formatInr(textOf(month, 'given')) },
            { label: t('accounts.closing'), value: formatInr(textOf(month, 'closing')) },
          ]} />
        </AppCard>
      ))}
      {lines.length === 0 ? <AppText muted>{t('pay.none')}</AppText> : null}
      {lines.length > 0 ? (
        <ListGroup>
          {lines.map((line) => {
            const type = textOf(line, 'type') as keyof typeof lineLabel;
            const earned = type === 'salary';
            return (
              <ListItem
                key={`${type}-${textOf(line, 'id')}`}
                icon={earned ? 'document' : 'wallet'}
                title={`${lineLabel[type] ? t(lineLabel[type]) : type} ${textOf(line, 'label')}`.trim()}
                subtitle={`${day(textOf(line, 'date'))} · ${t('pay.balance')} ${formatInr(textOf(line, 'balance'))}`}
                right={<AppText weight="semibold" tabular>{`${earned ? '+' : '−'}${formatInr(textOf(line, earned ? 'earned' : 'given'))}`}</AppText>}
              />
            );
          })}
        </ListGroup>
      ) : null}
    </>
  );
}

function AccrueSalary({ driverId, onOpen }: { driverId: number; onOpen: (action: SheetAction) => void }) {
  const { t } = useTranslation();
  // The month is chosen first because the server files a salary under its period.
  const month = today().slice(0, 7);
  const [year, number] = month.split('-').map(Number);
  const previous = new Date(Date.UTC(year, number - 2, 1)).toISOString().slice(0, 7);
  const open = (label: string) => {
    const [y, m] = label.split('-').map(Number);
    onOpen({
      title: t('pay.accrueSalary'),
      path: '/accounting/driver-salary-records',
      note: label,
      extra: { driver_id: driverId, period_label: label, period_start: `${label}-01`, period_end: new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10) },
      fields: [{ key: 'gross_amount', label: t('pay.salaryAmount'), type: 'amount' }],
    });
  };
  return (
    <View style={{ gap: space.sm }}>
      {[previous, month].map((label) => <AppButton key={label} variant="secondary" label={`${t('pay.accrueSalary')} ${label}`} onPress={() => open(label)} />)}
    </View>
  );
}
