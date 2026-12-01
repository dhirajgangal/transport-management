import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppCard } from '@/components/AppCard';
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
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canReadAccounting } from '@/features/accounting/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { layout } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function LedgerScreen({ side }: { side: 'party' | 'pump' }) {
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
  const [selected, setSelected] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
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
  const header = { title: side === 'party' ? t('accounts.partyLedger') : t('accounts.pumpLedger'), fallback: '/(app)/accounts' as const, icon: 'reports' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const statement = ledger.isError ? null : recordOf(ledger.data?.ledger);
  const lines = Array.isArray(statement?.lines)
    ? statement.lines.map(recordOf).filter((row): row is Record<string, unknown> => row !== null)
    : [];
  const choices = (side === 'party' ? options.data?.parties : options.data?.fuel_pumps) ?? [];
  return (
    <AppScreen scroll header={header}>
      <AppCard style={{ gap: layout.stackGap }}>
        <SelectInput label={t(side === 'party' ? 'accounts.party' : 'accounts.pumpName')} value={selected} onChange={setSelected} clearable={false} options={choices.map((item) => ({ id: String(item.id), label: item.label }))} />
        <DateField label={t('accounts.fromDate')} value={from} onChange={setFrom} />
        <DateField label={t('accounts.toDate')} value={to} onChange={setTo} />
      </AppCard>
      {ledger.isLoading ? <SkeletonLoader variant="detail" /> : null}
      {ledger.isError ? <ErrorState onRetry={() => { void ledger.refetch(); }} /> : null}
      {statement ? (
        <>
          <FinancialSummaryCard
            artwork={false}
            label={t(side === 'party' ? 'accounts.outstanding' : 'accounts.payables')}
            value={formatInr(textOf(statement, side === 'party' ? 'outstanding_receivables' : 'outstanding_payable'))}
          />
          <AppCard>
            <FactRows facts={[{ label: t('accounts.closing'), value: formatInr(textOf(statement, side === 'party' ? 'closing_balance' : 'closing_payable_balance')) }]} />
          </AppCard>
          <SectionHeader title={t('accounts.transactions')} />
          {lines.length === 0 ? <EmptyState title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          {lines.length > 0 ? (
            <ListGroup>
              {lines.map((row, index) => (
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
        </>
      ) : null}
    </AppScreen>
  );
}
