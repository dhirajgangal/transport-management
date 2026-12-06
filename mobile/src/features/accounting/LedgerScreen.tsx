import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { ExportButtons } from '@/features/accounting/ExportButtons';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canManagePartyLedger, canReadAccounting } from '@/features/accounting/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { layout } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function LedgerScreen({ side, initialId = '' }: { side: 'party' | 'pump'; initialId?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canReadAccounting(permissions) || permissions.includes(side === 'party' ? 'ledger.party.manage' : 'ledger.pump.manage'));
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: allowed,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const [selected, setSelected] = useState(initialId);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [search, setSearch] = useState('');
  const [shown, setShown] = useState(50);
  const ledger = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'ledger', side, selected, from, to),
    enabled: allowed && selected !== '',
    queryFn: async ({ signal }) => {
      const params = new URLSearchParams();
      if (from.trim()) params.set('from', from.trim());
      if (to.trim()) params.set('to', to.trim());
      const query = params.toString();
      const path = side === 'party'
        ? `/accounting/parties/${selected}/ledger${query ? `?${query}` : ''}`
        : `/accounting/fuel-pumps/${selected}/ledger${query ? `?${query}` : ''}`;
      return loadObject(path, signal);
    },
    retry: false,
  });
  const credit = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'ledger', 'outstanding', selected),
    enabled: allowed && side === 'party' && selected !== '',
    queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/parties/${selected}/outstanding`, signal)).outstanding),
    retry: false,
  });
  const header = { title: side === 'party' ? t('accounts.partyLedger') : t('accounts.pumpLedger'), fallback: '/(app)/accounts' as const, icon: side === 'party' ? 'party-ledger' as const : 'pump-ledger' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const statement = ledger.isError ? null : recordOf(ledger.data?.ledger);
  const lines = Array.isArray(statement?.lines)
    ? statement.lines.map(recordOf).filter((row): row is Record<string, unknown> => row !== null)
    : [];
  const open = side === 'party' && Array.isArray(credit.data?.receivables)
    ? credit.data.receivables.map(recordOf).filter((row): row is Record<string, unknown> => row !== null)
    : [];
  const needle = search.trim().toLowerCase();
  const matching = needle ? lines.filter((row) => ['reference', 'debit', 'credit'].map((key) => textOf(row, key)).join(' ').toLowerCase().includes(needle)) : lines;
  const choices = (side === 'party' ? options.data?.parties : options.data?.fuel_pumps) ?? [];
  return (
    <AppScreen scroll header={header}>
      <AppCard style={{ gap: layout.stackGap }}>
        <SelectInput label={t(side === 'party' ? 'accounts.party' : 'accounts.pumpName')} value={selected} onChange={(value) => { setSelected(value); setShown(50); }} clearable={false} options={choices.map((item) => ({ id: String(item.id), label: item.label }))} />
        <DateField label={t('accounts.fromDate')} value={from} onChange={setFrom} />
        <DateField label={t('accounts.toDate')} value={to} onChange={setTo} />
        <AppInput label={t('ledger.search')} value={search} onChangeText={(value) => { setSearch(value); setShown(50); }} />
      </AppCard>
      {selected ? <ExportButtons type={side === 'party' ? 'party_ledger' : 'pump_ledger'} id={Number(selected)} from={from} to={to} filters={search.trim() ? { q: search.trim() } : undefined} /> : null}
      {ledger.isLoading ? <SkeletonLoader variant="detail" /> : null}
      {ledger.isError ? <ErrorState onRetry={() => { void ledger.refetch(); }} /> : null}
      {statement ? (
        <>
          <FinancialSummaryCard
            artwork={false}
            label={t(side === 'party' ? 'accounts.outstanding' : 'accounts.payables')}
            value={formatInr(textOf(statement, side === 'party' ? 'outstanding_receivables' : 'outstanding_payable'))}
          />
          <AppCard variant="premium">
            <FactRows facts={[
              ...(side === 'party' && from ? [{ label: t('ledger.broughtForward'), value: formatInr(textOf(statement, 'opening_balance')) }] : []),
              { label: t('accounts.closing'), value: formatInr(textOf(statement, side === 'party' ? 'closing_balance' : 'closing_payable_balance')) },
              ...(side === 'party' && credit.data ? [
                { label: t('ledger.overdue'), value: formatInr(textOf(credit.data, 'overdue_total')) },
                { label: t('ledger.bucket.missing_due_date'), value: formatInr(textOf(credit.data, 'missing_due_date_total')) },
              ] : []),
            ]} />
          </AppCard>
          {side === 'party' && canManagePartyLedger(permissions) ? (
            <AppButton label={t('ledger.recordReceipt')} onPress={() => router.push(`/(app)/accounts/entry?kind=receipt&party=${selected}` as '/(app)/accounts')} />
          ) : null}
          {open.length > 0 ? (
            <>
              <SectionHeader title={t('ledger.dueList')} />
              <ListGroup>
                {open.map((row) => {
                  const late = Number(row.days_overdue) || 0;
                  const due = textOf(row, 'due_date');
                  return (
                    <ListItem
                      key={String(row.id)}
                      icon="document"
                      title={formatInr(textOf(row, 'outstanding_amount'))}
                      subtitle={[
                        readableDate(textOf(row, 'accounting_date'), locale),
                        due ? t('ledger.dueOn', { date: readableDate(due, locale) }) : t('ledger.bucket.missing_due_date'),
                      ].join(' · ')}
                      right={late > 0 ? <StatusBadge label={t('ledger.daysLate', { count: late })} tone="error" /> : undefined}
                    />
                  );
                })}
              </ListGroup>
            </>
          ) : null}
          <SectionHeader title={t('accounts.transactions')} />
          {matching.length === 0 ? <EmptyState scene={side === 'party' ? 'partyLedger' : 'pumpLedger'} plain title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          {matching.length > 0 ? (
            <ListGroup>
              {matching.slice(0, shown).map((row, index) => (
                <ListItem
                  key={`${textOf(row, 'reference')}-${index}`}
                  icon="document"
                  title={textOf(row, 'reference')}
                  subtitle={readableDate(textOf(row, 'date'), locale)}
                  right={<AppText variant="caption" weight="semibold" tabular style={{ textAlign: 'right' }}>{`${t('accounts.debit')} ${formatInr(textOf(row, 'debit'))}\n${t('accounts.credit')} ${formatInr(textOf(row, 'credit'))}`}</AppText>}
                />
              ))}
            </ListGroup>
          ) : null}
          {matching.length > shown ? <AppButton label={t('ledger.more')} variant="secondary" onPress={() => setShown((count) => count + 50)} /> : null}
        </>
      ) : null}
    </AppScreen>
  );
}
