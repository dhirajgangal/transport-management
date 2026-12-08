import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQueries, useQuery } from '@tanstack/react-query';

import { isFeatureRefusal } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { FilterBar } from '@/components/FilterBar';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { loadObject, loadRows } from '@/features/accounting/accountingApi';
import { periodRange, type Period } from '@/features/home/dashboardData';
import { textOf } from '@/features/operations/contract';
import { REPORT_READS } from '@/features/subscription/features';
import { useFeatures } from '@/features/subscription/useFeatures';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;
const record = (value: unknown): Row | null => (value && typeof value === 'object' ? (value as Row) : null);
const SHOWN_ACCOUNTS = 4;

/**
 * Each cash and bank balance, and money in and out for a month. Every amount is a string
 * the server sent: nothing is added up here.
 */
export function MoneySection() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { userId, companyId } = useTenantScope();
  const scope = { userId, companyId };
  const [period, setPeriod] = useState<Period>('month');
  const range = periodRange(period);
  const features = useFeatures();
  const mayFlow = features.has(...REPORT_READS.cashFlow);
  const accounts = useQuery({
    queryKey: tenantKey(scope, 'payment-accounts'),
    queryFn: ({ signal }) => loadRows('/accounting/payment-accounts', 'payment_accounts', signal),
    retry: false,
  });
  const active = (accounts.data ?? []).filter((row) => textOf(row, 'status') !== 'inactive');
  const shown = active.slice(0, SHOWN_ACCOUNTS);
  const balances = useQueries({
    queries: shown.map((row) => ({
      queryKey: tenantKey(scope, 'dashboard', 'balance', textOf(row, 'id')),
      queryFn: async ({ signal }: { signal: AbortSignal }) => textOf(record((await loadObject(`/accounting/payment-accounts/${textOf(row, 'id')}/statement`, signal)).statement) ?? {}, 'closing_balance'),
      retry: false,
    })),
  });
  const flow = useQuery({
    queryKey: tenantKey(scope, 'dashboard', 'cash-flow', range.from, range.to),
    enabled: features.ready && mayFlow,
    queryFn: async ({ signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/reports/tables/cash_flow?from_date=${range.from}&to_date=${range.to}`, signal });
      const chart = record(response.data.report)?.chart;
      return (Array.isArray(chart) ? chart : []).map(record).filter((row): row is Row => row !== null);
    },
    retry: false,
  });
  const money = (value: string | null | undefined) => (value ? formatInr(value) : t('dashboard.unavailableValue'));
  const flowLocked = !mayFlow || isFeatureRefusal(flow.error);
  // Bar lengths only compare the two server figures; the amounts beside them are shown as sent.
  const items = (flowLocked ? [] : flow.data ?? []).map((row) => ({ key: textOf(row, 'label'), value: textOf(row, 'value') }));
  const largest = Math.max(0, ...items.map((item) => Math.abs(Number(item.value)) || 0));

  return (
    <>
      <SectionHeader title={t('dash.money')} action={{ label: t('dashboard.seeAll'), onPress: () => router.push('/(app)/accounts') }} />
      <ListGroup>
        {shown.map((row, index) => (
          <ListItem
            key={textOf(row, 'id')}
            icon="wallet"
            title={textOf(row, 'name')}
            subtitle={t(textOf(row, 'account_type') === 'cash' ? 'dash.cash' : 'dash.bank')}
            right={<AppText weight="semibold" tabular>{money(balances[index]?.data)}</AppText>}
            onPress={() => router.push(`/(app)/accounts/statement/payment/${textOf(row, 'id')}`)}
          />
        ))}
        {accounts.isSuccess && active.length === 0 ? (
          <ListItem icon="wallet" title={t('dash.noAccounts')} onPress={() => router.push('/(app)/accounts/payments')} />
        ) : null}
        {active.length > shown.length ? (
          <ListItem icon="wallet" title={t('dash.moreAccounts', { count: active.length - shown.length })} onPress={() => router.push('/(app)/accounts/payments')} />
        ) : null}
      </ListGroup>
      {accounts.isError ? <AppText variant="caption" muted>{t('dashboard.figureUnavailable')}</AppText> : null}

      <AppCard style={{ gap: space.md }}>
        <AppText variant="label">{t('dash.cashFlow')}</AppText>
        {flowLocked ? <AppText variant="caption" muted>{t('dash.notInPlan')}</AppText> : (
          <FilterBar
            options={[{ id: 'month', label: t('dash.thisMonth') }, { id: 'last', label: t('dash.lastMonth') }]}
            value={period}
            onChange={(id) => setPeriod(id as Period)}
          />
        )}
        {flow.isLoading ? <SkeletonLoader rows={2} /> : null}
        {!flowLocked && flow.isError ? <AppText variant="caption" muted>{t('dashboard.figureUnavailable')}</AppText> : null}
        {!flowLocked && flow.isSuccess && largest === 0 ? <AppText variant="caption" muted>{t('dash.noMovement')}</AppText> : null}
        {largest > 0 ? items.map((item) => (
          <View key={item.key} accessible style={{ gap: space.xs }}>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', gap: space.sm }}>
              <AppText variant="caption">{t(item.key === 'money_in' ? 'dash.moneyIn' : 'dash.moneyOut')}</AppText>
              <AppText variant="label" tabular>{formatInr(item.value)}</AppText>
            </View>
            <View style={{ height: 8, borderRadius: 4, width: `${Math.max(2, (Math.abs(Number(item.value)) / largest) * 100)}%`, backgroundColor: item.key === 'money_in' ? colors.success : colors.warning }} />
          </View>
        )) : null}
        <AppText variant="caption" muted>{t('dash.notProfit')}</AppText>
      </AppCard>
    </>
  );
}
