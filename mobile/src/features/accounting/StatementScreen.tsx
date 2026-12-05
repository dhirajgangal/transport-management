import { AppScreen } from '@/components/AppScreen';
import { useState } from 'react';
import { RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { DateField } from '@/components/DateField';
import { ExportButtons } from '@/features/accounting/ExportButtons';
import { AppCard } from '@/components/AppCard';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { AppText } from '@/components/AppText';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { StatisticCard } from '@/components/StatisticCard';
import { valueLabel } from '@/features/shared/labels';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { InfoNote } from '@/components/InfoNote';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canReadStatement, hasPermission, liveProviderEnabled, type StatementKind } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatBusinessDate, formatInr } from '@/utils/money';

const SHOWN = 50;

export function StatementScreen({ kind, id }: { kind: StatementKind; id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && canReadStatement(kind, permissions);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [search, setSearch] = useState('');
  const [shown, setShown] = useState(SHOWN);
  const range = [from ? `from=${from}` : '', to ? `to=${to}` : ''].filter(Boolean).join('&');
  const path = kind === 'payment'
    ? `/accounting/payment-accounts/${id}/statement${range ? `?${range}` : ''}`
    : kind === 'fastag'
      ? `/accounting/fastag-accounts/${id}/statement`
      : kind === 'current' ? `/accounting/partner-current-accounts/${id}/statement` : `/accounting/partner-capital-accounts/${id}/statement`;
  const locale = usePreferenceStore((state) => state.locale);
  const { colors } = useTheme();
  const refreshColors = useRefreshColors();
  // A live query: an entry saved on top of this screen invalidates it, so the figures are current on return.
  const statement = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'statement', kind, id, kind === 'payment' ? range : ''),
    queryFn: ({ signal }) => loadObject(path, signal),
    enabled: allowed,
    retry: false,
  });

  const header = { title: t('accounts.statement'), fallback: '/(app)/accounts' as const, icon: 'reports' as const };
  if (!allowed) {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }

  const error = readClassified(statement?.error);
  if (statement.isPending) {
    return (
      <AppScreen header={header}>
        <SkeletonLoader variant="detail" />
      </AppScreen>
    );
  }
  if (statement.isError || !statement.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated' || error?.code === 'identity_changed') {
      return (
        <AppScreen header={header}>
          <PermissionDeniedState onBack={() => router.back()} />
        </AppScreen>
      );
    }
    return (
      <AppScreen header={header}>
        <ErrorState onRetry={() => { void statement.refetch(); }} />
      </AppScreen>
    );
  }

  const data = statement.data;
  const payment = recordOf(data.statement);
  const capital = recordOf(kind === 'current' ? data.current_statement : data.capital_statement);
  const headline = kind === 'payment'
    ? { label: t('accounts.currentBalance'), value: textOf(payment ?? {}, 'closing_balance') }
    : kind === 'fastag'
      ? { label: t('accounts.balance'), value: textOf(data, 'calculated_balance') }
      : { label: t(kind === 'current' ? 'pt.owed' : 'accounts.closing'), value: textOf(capital ?? {}, 'balance') };
  const opening = kind === 'fastag' && textOf(data, 'opening_balance')
    ? data.opening_balance_known === false ? t('accounts.unknown') : formatInr(textOf(data, 'opening_balance'))
    : '';
  // The server lists oldest first; the newest are the ones people look for.
  // Payment statement lines are journal lines and carry no `id`, so they are not filtered by one.
  const raw = kind === 'payment' ? payment?.lines : kind === 'fastag' ? data.transactions : capital?.lines;
  const all = (Array.isArray(raw) ? raw : []).map(recordOf).filter((row): row is Record<string, unknown> => row !== null);
  // The payment statement is filtered by the server; the wallet and capital rows are filtered here.
  const needle = search.trim().toLowerCase();
  const matching = all.filter((row) => {
    const date = textOf(row, 'date');
    if (kind !== 'payment' && ((from && date < from) || (to && date > to))) return false;
    return !needle || [textOf(row, 'journal_number'), textOf(row, 'description'), textOf(row, 'amount'), textOf(row, 'debit'), textOf(row, 'credit'), valueLabel(t, textOf(row, kind === 'payment' ? 'source_type' : 'type'))].join(' ').toLowerCase().includes(needle);
  });
  const rows = matching.slice(-shown).reverse();
  const manageWallet = kind === 'fastag' && hasPermission(permissions, 'fastag.manage');
  const transfers = kind === 'payment' && hasPermission(permissions, 'accounting.manage');
  const entry = (name: 'recharge' | 'toll' | 'transfer' | 'refund' | 'aggregate') => () => router.push({ pathname: '/(app)/accounts/entry', params: name === 'transfer' ? { kind: name } : { kind: name, account: String(id) } });
  return (
    <AppScreen
      scroll
      header={{ ...header, subtitle: textOf(payment ?? {}, 'name') || textOf(recordOf(data.account) ?? {}, 'name') || undefined }}
      refreshControl={<RefreshControl {...refreshColors} refreshing={false} onRefresh={() => { void statement.refetch(); }} />}
      footer={manageWallet ? (
        <>
          <AppButton label={t('accounts.form.recharge')} trailing="›" onPress={entry('recharge')} />
          <AppButton label={t('accounts.form.toll')} variant="secondary" onPress={entry('toll')} />
        </>
      ) : transfers ? <AppButton label={t('accounts.form.transfer')} trailing="›" onPress={entry('transfer')} /> : undefined}
    >
      {kind === 'fastag' && !liveProviderEnabled() ? <InfoNote text={t('accounts.liveFastagOff')} /> : null}
      {headline.value ? <FinancialSummaryCard artwork={false} label={headline.label} value={formatInr(headline.value)} /> : null}
      {kind === 'fastag' ? <AppButton label={t('fastag.walletTitle')} variant="secondary" onPress={() => router.push(`/(app)/accounts/fastag-wallet/${id}` as '/(app)/accounts')} /> : null}
      {manageWallet ? (
        <View style={{ flexDirection: 'row', gap: space.md }}>
          <View style={{ flex: 1 }}><AppButton label={t('accounts.form.refund')} variant="secondary" onPress={entry('refund')} /></View>
          <View style={{ flex: 1 }}><AppButton label={t('accounts.form.aggregate')} variant="secondary" onPress={entry('aggregate')} /></View>
        </View>
      ) : null}
      {kind === 'payment' && from && textOf(payment ?? {}, 'opening_balance') ? <AppCard><FactRows facts={[{ label: t('ledger.broughtForward'), value: formatInr(textOf(payment!, 'opening_balance')) }]} /></AppCard> : null}
      {opening ? <AppCard><FactRows facts={[{ label: t('accounts.opening'), value: opening }]} /></AppCard> : null}
      {kind === 'payment' && textOf(payment ?? {}, 'total_debit') ? (
        <View style={{ flexDirection: 'row', gap: space.md }}>
          <StatisticCard label={t('accounts.moneyIn')} value={formatInr(textOf(payment!, 'total_debit'))} />
          <StatisticCard label={t('accounts.moneyOut')} value={formatInr(textOf(payment!, 'total_credit'))} />
        </View>
      ) : null}
      <AppCard style={{ gap: space.md }}>
        <DateField label={t('accounts.fromDate')} value={from} onChange={setFrom} />
        <DateField label={t('accounts.toDate')} value={to} onChange={setTo} />
        <AppInput label={t('ledger.search')} value={search} onChangeText={setSearch} />
      </AppCard>
      <ExportButtons type={kind === 'payment' ? 'payment_account_statement' : kind === 'fastag' ? 'fastag_statement' : kind === 'current' ? 'partner_current_statement' : 'capital_statement'} id={id} from={from} to={to} />
      <SectionHeader title={t('accounts.transactions')} />
      {rows.length === 0 ? <AppText muted>{t('accounts.noTransactions')}</AppText> : (
        <ListGroup>
          {rows.map((row, index) => {
            const signed = kind === 'payment'
              ? Number(textOf(row, 'debit')) > 0 ? textOf(row, 'debit') : `-${textOf(row, 'credit')}`
              : textOf(row, 'signed_amount');
            const out = signed.startsWith('-');
            const date = textOf(row, 'date');
            return (
              <ListItem
                key={`${textOf(row, 'id') || textOf(row, 'journal_entry_id')}-${index}`}
                icon="reports"
                title={valueLabel(t, textOf(row, kind === 'payment' ? 'source_type' : 'type'))}
                subtitle={[date ? formatBusinessDate(date, locale) : '', textOf(row, 'journal_number')].filter(Boolean).join(' · ')}
                right={(
                  <AppText weight="semibold" tabular style={{ color: out ? colors.error : colors.success }}>
                    {`${out ? '−' : '+'}${formatInr(signed.replace(/^-/, ''))}`}
                  </AppText>
                )}
              />
            );
          })}
        </ListGroup>
      )}
      {matching.length > rows.length ? <AppButton label={t('ledger.more')} variant="secondary" onPress={() => setShown((count) => count + SHOWN)} /> : null}
    </AppScreen>
  );
}
