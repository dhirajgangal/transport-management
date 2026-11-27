import { Pressable, ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppText } from '@/components/AppText';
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
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function AccountsHome() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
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
  if (!allowed) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }
  const outstanding = reportOutstanding((receivables.data?.receivables_report as Record<string, unknown> | undefined) ?? null);
  const payableTotal = reportOutstanding((payables.data?.payables_report as Record<string, unknown> | undefined) ?? null);
  const counts = unallocatedCounts((unallocated.data?.unallocated as Record<string, unknown> | undefined) ?? null);
  const links = [
    { href: '/(app)/accounts/chart', label: t('accounts.chart') },
    { href: '/(app)/accounts/journals', label: t('accounts.journals') },
    { href: '/(app)/accounts/periods', label: t('accounts.periods') },
    { href: '/(app)/accounts/payments', label: t('accounts.paymentAccounts') },
    ...(canManageAccounting(permissions) ? [{ href: '/(app)/accounts/entry?kind=transfer', label: t('accounts.form.transfer') }] : []),
    ...(canManagePartyLedger(permissions) || canReadAccounting(permissions) ? [{ href: '/(app)/accounts/party', label: t('accounts.partyLedger') }] : []),
    { href: '/(app)/accounts/receipts', label: t('accounts.receipts') },
    { href: '/(app)/accounts/pump', label: t('accounts.pumpLedger') },
    { href: '/(app)/accounts/pump-payments', label: t('accounts.pumpPayments') },
    ...(hasPermission(permissions, 'loans.read', 'loans.manage') ? [{ href: '/(app)/accounts/loans', label: t('accounts.loans') }] : []),
    ...(hasPermission(permissions, 'loans.manage') ? [{ href: '/(app)/accounts/entry?kind=emi', label: t('accounts.form.emi') }] : []),
    ...(hasPermission(permissions, 'cash_credit.read', 'cash_credit.manage') ? [{ href: '/(app)/accounts/cash-credit', label: t('accounts.cashCredit') }] : []),
    ...(hasPermission(permissions, 'cash_credit.manage') ? [{ href: '/(app)/accounts/entry?kind=drawdown', label: t('accounts.form.drawdown') }, { href: '/(app)/accounts/entry?kind=repay', label: t('accounts.form.repay') }, { href: '/(app)/accounts/entry?kind=interest', label: t('accounts.form.interest') }] : []),
    ...(hasPermission(permissions, 'driver_compensation.manage') ? [{ href: '/(app)/accounts/entry?kind=salary-pay', label: t('accounts.form.salary-pay') }] : []),
    ...(hasPermission(permissions, 'fastag.manage') ? [{ href: '/(app)/accounts/entry?kind=aggregate', label: t('accounts.form.aggregate') }, { href: '/(app)/accounts/entry?kind=refund', label: t('accounts.form.refund') }] : []),
    ...(hasPermission(permissions, 'capital.read', 'capital.manage') ? [{ href: '/(app)/accounts/capital', label: t('accounts.capital') }, { href: '/(app)/accounts/acquisitions', label: t('accounts.acquisitions') }] : []),
    ...(hasPermission(permissions, 'fastag.read', 'fastag.manage', 'fastag.import') ? [{ href: '/(app)/accounts/fastag', label: t('accounts.fastag') }, { href: '/(app)/accounts/fastag-imports', label: t('accounts.imports') }, { href: '/(app)/accounts/fastag-reconciliation', label: t('accounts.reconciliation') }] : []),
    ...(hasPermission(permissions, 'expenses.post') ? [{ href: '/(app)/accounts/fixed', label: t('accounts.fixedExpenses') }] : []),
    ...(hasPermission(permissions, 'expenses.enter', 'expenses.manage', 'accounting.manage') && !hasPermission(permissions, 'expenses.post') ? [{ href: '/(app)/accounts/entry?kind=fixed', label: t('accounts.fixedExpenses') }] : []),
    ...(hasPermission(permissions, 'driver_compensation.manage', 'driver_salary.read') ? [{ href: '/(app)/accounts/compensation', label: t('accounts.compensation') }] : []),
    ...(hasPermission(permissions, 'trips.commercial.read') ? [{ href: '/(app)/accounts/settlement', label: t('accounts.settlement') }] : []),
  ];
  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('accounts.title')}</AppText>
      <AppText muted>{t('accounts.incomeUnavailable')}</AppText>
      <Tile label={t('accounts.outstanding')} value={receivables.isError || receivables.isLoading ? t('dashboard.unavailableValue') : formatInr(outstanding)} note={t('accounts.recognisedOnly')} />
      <Tile label={t('accounts.payables')} value={payables.isError || payables.isLoading ? t('dashboard.unavailableValue') : formatInr(payableTotal)} />
      <Tile label={t('accounts.unallocated')} value={`${counts.receipts} / ${counts.payments}`} note={t('accounts.unallocatedNote')} />
      {links.map((link) => (
        <Pressable key={link.href} accessibilityRole="button" onPress={() => router.push(link.href as '/(app)/accounts/chart')} style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16 }}>
          <AppText weight="semibold">{link.label}</AppText>
        </Pressable>
      ))}
      {!canManagePumpLedger(permissions) && !canManagePartyLedger(permissions) ? <AppText muted>{t('accounts.readOnly')}</AppText> : null}
    </ScrollView>
  );
}

function Tile({ label, value, note }: { label: string; value: string; note?: string }) {
  const { colors } = useTheme();
  return (
    <View style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 4 }}>
      <AppText muted>{label}</AppText>
      <AppText weight="bold" style={{ fontSize: 22 }}>{value}</AppText>
      {note ? <AppText muted>{note}</AppText> : null}
    </View>
  );
}
