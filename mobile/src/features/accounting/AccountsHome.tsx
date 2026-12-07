import { Fragment } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { useFeatures } from '@/features/subscription/useFeatures';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import type { KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { StatisticCard } from '@/components/StatisticCard';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject } from '@/features/accounting/accountingApi';
import {
  canManageAccounting,
  canManagePartyLedger,
  canManagePumpLedger,
  canReadAccounting,
  hasPermission,
  reportOutstanding,
  unallocatedCounts,
} from '@/features/accounting/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatInr } from '@/utils/money';

export function AccountsHome() {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const allowed = authenticated && canReadAccounting(permissions);
  const receivables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-receivables'),
    enabled: allowed,
    queryFn: ({ signal }) => loadObject('/accounting/reports/receivables', signal),
    retry: false,
  });
  const payables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-payables'),
    enabled: allowed,
    queryFn: ({ signal }) => loadObject('/accounting/reports/payables', signal),
    retry: false,
  });
  const unallocated = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-unallocated'),
    enabled: allowed,
    queryFn: ({ signal }) => loadObject('/accounting/reports/unallocated', signal),
    retry: false,
  });
  const header = { title: t('accounts.title'), back: false, icon: 'wallet' as const };
  if (!allowed) {
    return (
      <AppScreen edges={['top']} header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }
  const outstanding = reportOutstanding((receivables.data?.receivables_report as Record<string, unknown> | undefined) ?? null);
  const payableTotal = reportOutstanding((payables.data?.payables_report as Record<string, unknown> | undefined) ?? null);
  const counts = unallocatedCounts((unallocated.data?.unallocated as Record<string, unknown> | undefined) ?? null);
  const link = (shown: boolean, href: string, label: string, icon: KitIconName) => (shown && features.allows(href) ? [{ href, label, icon }] : []);
  const has = (...names: string[]) => hasPermission(permissions, ...names);
  const groups = [
    {
      title: t('accounts.groupBooks'),
      links: [
        ...link(has('reports.profit.read', 'reports.read', 'accounting.read'), '/(app)/accounts/reports', t('rep.title'), 'analytics'),
        ...link(has('accounting.manage', 'periods.manage'), '/(app)/accounts/closing', t('rep.closing'), 'trip'),
        ...link(true, '/(app)/accounts/chart', t('accounts.chart'), 'chart-accounts'),
        ...link(true, '/(app)/accounts/journals', t('accounts.journals'), 'document'),
        ...link(true, '/(app)/accounts/periods', t('accounts.periods'), 'trip'),
        ...link(true, '/(app)/accounts/payments', t('accounts.paymentAccounts'), 'wallet'),
        ...link(canManageAccounting(permissions), '/(app)/accounts/entry?kind=transfer', t('accounts.form.transfer'), 'sync'),
      ],
    },
    {
      title: t('accounts.groupParties'),
      links: [
        ...link(canManagePartyLedger(permissions) || canReadAccounting(permissions), '/(app)/accounts/party', t('accounts.partyLedger'), 'party-ledger'),
        ...link(true, '/(app)/accounts/receipts', t('accounts.receipts'), 'collection'),
        ...link(true, '/(app)/accounts/pump', t('accounts.pumpLedger'), 'pump-ledger'),
        ...link(true, '/(app)/accounts/pump-payments', t('accounts.pumpPayments'), 'payment'),
        ...link(true, '/(app)/accounts/outstanding?side=receivable', t('ledger.receivables'), 'party-ledger'),
        ...link(true, '/(app)/accounts/outstanding?side=payable', t('ledger.payables'), 'pump-ledger'),
        ...link(true, '/(app)/accounts/unallocated', t('ledger.unallocated'), 'filter'),
        ...link(canManageAccounting(permissions), '/(app)/accounts/opening-balance', t('ledger.opening'), 'document'),
      ],
    },
    {
      title: t('accounts.groupLoans'),
      links: [
        ...link(has('loans.read', 'loans.manage'), '/(app)/accounts/loans', t('accounts.loans'), 'loan'),
        ...link(has('cash_credit.read', 'cash_credit.manage'), '/(app)/accounts/cash-credit', t('accounts.cashCredit'), 'cash-credit'),
      ],
    },
    {
      title: t('accounts.groupDriver'),
      links: [
        ...link(has('driver_compensation.manage'), '/(app)/accounts/entry?kind=salary-pay', t('accounts.form.salary-pay'), 'payment'),
        ...link(has('driver_compensation.manage', 'driver_salary.read'), '/(app)/accounts/compensation', t('accounts.compensation'), 'driver'),
        ...link(has('trips.commercial.read'), '/(app)/accounts/settlement', t('accounts.settlement'), 'settlement'),
        ...link(has('expenses.post'), '/(app)/accounts/fixed', t('accounts.fixedExpenses'), 'expense'),
        ...link(has('expenses.enter', 'expenses.manage', 'accounting.manage') && !has('expenses.post'), '/(app)/accounts/entry?kind=fixed', t('accounts.fixedExpenses'), 'expense'),
      ],
    },
    {
      title: t('accounts.groupFastag'),
      links: [
        ...link(has('fastag.read', 'fastag.manage', 'fastag.import'), '/(app)/accounts/fastag', t('accounts.fastag'), 'toll'),
        ...link(has('fastag.manage'), '/(app)/accounts/entry?kind=aggregate', t('accounts.form.aggregate'), 'toll'),
        ...link(has('fastag.manage'), '/(app)/accounts/entry?kind=refund', t('accounts.form.refund'), 'wallet'),
        ...link(has('fastag.read', 'fastag.manage', 'fastag.import'), '/(app)/accounts/fastag-imports', t('accounts.imports'), 'document'),
        ...link(has('fastag.read', 'fastag.manage', 'fastag.import'), '/(app)/accounts/fastag-reconciliation', t('accounts.reconciliation'), 'filter'),
        ...link(has('fastag.read', 'fastag.manage'), '/(app)/accounts/fastag-tolls', t('fastag.tollReport'), 'analytics'),
        ...link(has('online_toll.manage', 'fastag.manage', 'accounting.manage'), '/(app)/accounts/online-toll', t('toll.title'), 'toll'),
      ],
    },
    {
      title: t('accounts.groupPartners'),
      links: [
        ...link(has('capital.read', 'capital.manage'), '/(app)/accounts/capital', t('accounts.capital'), 'capital'),
        ...link(has('capital.read', 'capital.manage'), '/(app)/accounts/acquisitions', t('accounts.acquisitions'), 'vehicles'),
      ],
    },
  ].filter((group) => group.links.length > 0);
  return (
    <AppScreen scroll edges={['top']} header={header}>
      <AppText variant="caption" muted>{t('accounts.incomeUnavailable')}</AppText>
      <StatisticCard label={t('accounts.outstanding')} value={receivables.isError || receivables.isLoading ? t('dashboard.unavailableValue') : formatInr(outstanding)} note={t('accounts.recognisedOnly')} />
      <StatisticCard label={t('accounts.payables')} value={payables.isError || payables.isLoading ? t('dashboard.unavailableValue') : formatInr(payableTotal)} />
      <StatisticCard label={t('accounts.unallocated')} value={`${counts.receipts} / ${counts.payments}`} note={t('accounts.unallocatedNote')} />
      {groups.map((group) => (
        <Fragment key={group.title}>
          <SectionHeader title={group.title} />
          <ListGroup>
            {group.links.map((item) => (
              <ListItem key={item.href} icon={item.icon} title={item.label} onPress={() => router.push(item.href as '/(app)/accounts/chart')} />
            ))}
          </ListGroup>
        </Fragment>
      ))}
      {!canManagePumpLedger(permissions) && !canManagePartyLedger(permissions) ? <AppText muted>{t('accounts.readOnly')}</AppText> : null}
    </AppScreen>
  );
}
