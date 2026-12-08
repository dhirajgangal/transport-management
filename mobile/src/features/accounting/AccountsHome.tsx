import { Fragment, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { isFeatureRefusal } from '@/api/errors';
import { REPORT_READS } from '@/features/subscription/features';
import { useFeatures } from '@/features/subscription/useFeatures';
import { AppButton } from '@/components/AppButton';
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
  const [advanced, setAdvanced] = useState(false);
  const allowed = authenticated && canReadAccounting(permissions);
  const mayReceivables = features.has(...REPORT_READS.receivables);
  const mayPayables = features.has(...REPORT_READS.payables);
  const mayUnallocated = features.has(...REPORT_READS.unallocated);
  const receivables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-receivables'),
    enabled: allowed && features.ready && mayReceivables,
    queryFn: ({ signal }) => loadObject('/accounting/reports/receivables', signal),
    retry: false,
  });
  const payables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-payables'),
    enabled: allowed && features.ready && mayPayables,
    queryFn: ({ signal }) => loadObject('/accounting/reports/payables', signal),
    retry: false,
  });
  const unallocated = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-unallocated'),
    enabled: allowed && features.ready && mayUnallocated,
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
  // A figure the plan leaves out, or one that did not arrive, is a dash: never zero.
  const figure = (may: boolean, query: { isSuccess: boolean; error: unknown }, value: string, note?: string) => {
    const locked = !may || isFeatureRefusal(query.error);
    return {
      value: !locked && query.isSuccess ? value : t('dashboard.unavailableValue'),
      note: locked ? t('dash.notInPlan') : query.error ? t('dashboard.figureUnavailable') : note,
    };
  };
  const link = (shown: boolean, href: string, label: string, icon: KitIconName) => (shown && features.allows(href) ? [{ href, label, icon }] : []);
  const has = (...names: string[]) => hasPermission(permissions, ...names);
  const groups = [
    {
      title: t('accounts.groupDaily'),
      links: [
        ...link(canManagePartyLedger(permissions) || canReadAccounting(permissions), '/(app)/accounts/party', t('accounts.partyLedger'), 'party-ledger'),
        ...link(true, '/(app)/accounts/receipts', t('accounts.receipts'), 'collection'),
        ...link(true, '/(app)/accounts/pump', t('accounts.pumpLedger'), 'pump-ledger'),
        ...link(true, '/(app)/accounts/pump-payments', t('accounts.pumpPayments'), 'payment'),
        ...link(true, '/(app)/accounts/outstanding?side=receivable', t('ledger.receivables'), 'party-ledger'),
        ...link(true, '/(app)/accounts/outstanding?side=payable', t('ledger.payables'), 'pump-ledger'),
        ...link(has('driver_compensation.manage'), '/(app)/accounts/entry?kind=salary-pay', t('accounts.form.salary-pay'), 'payment'),
      ],
    },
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
      <StatisticCard {...figure(mayReceivables, receivables, formatInr(outstanding), t('accounts.recognisedOnly'))} label={t('accounts.outstanding')} />
      <StatisticCard {...figure(mayPayables, payables, formatInr(payableTotal))} label={t('accounts.payables')} />
      <StatisticCard {...figure(mayUnallocated, unallocated, `${counts.receipts} / ${counts.payments}`, t('accounts.unallocatedNote'))} label={t('accounts.unallocated')} />
      {/* Everyday money first; books, loans and the rest wait behind one button. */}
      {groups.filter((group, index) => advanced || index === 0).map((group) => (
        <Fragment key={group.title}>
          <SectionHeader title={group.title} />
          <ListGroup>
            {group.links.map((item) => (
              <ListItem key={item.href} icon={item.icon} title={item.label} onPress={() => router.push(item.href as '/(app)/accounts/chart')} />
            ))}
          </ListGroup>
        </Fragment>
      ))}
      {groups.length > 1 ? <AppButton label={t(advanced ? 'accounts.hideAdvanced' : 'accounts.advanced')} variant="secondary" onPress={() => setAdvanced((open) => !open)} /> : null}
      {!canManagePumpLedger(permissions) && !canManagePartyLedger(permissions) ? <AppText muted>{t('accounts.readOnly')}</AppText> : null}
    </AppScreen>
  );
}
