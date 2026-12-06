import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { loadObject, loadRows, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());

function useCapital() {
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && hasPermission(permissions, 'capital.read', 'capital.manage');
  const key = (...parts: string[]) => tenantKey({ userId, companyId }, ...(parts as [string]));
  const options = useQuery({ queryKey: key('masters-dropdowns'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadDropdowns(signal) });
  const names = (kind: 'partners' | 'vehicles') => (options.data?.[kind] ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  return { allowed, manage: allowed && permissions.includes('capital.manage'), key, names };
}

/** Each partner's capital and current accounts. A current balance is money the company owes the partner. */
export function PartnerAccountsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { allowed, manage, key, names } = useCapital();
  const [action, setAction] = useState<SheetAction | null>(null);
  const capital = useQuery({ queryKey: key('accounting-list', 'capital-accounts'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/partner-capital-accounts', 'partner_capital_accounts', signal) });
  const current = useQuery({ queryKey: key('accounting-list', 'current-accounts'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/partner-current-accounts', 'partner_current_accounts', signal) });
  const header = { title: t('pt.accounts'), fallback: '/(app)/accounts' as const, icon: 'partner' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const go = (path: string) => () => router.push(path as '/(app)/accounts');
  const partner = { key: 'partner_id', label: t('accounts.partner'), type: 'choice' as const, options: names('partners') };
  const money = (title: string, type: 'opening' | 'payment'): SheetAction => ({
    title, path: '/accounting/partner-current-transactions', extra: { transaction_type: type }, note: t('pt.currentNote'),
    fields: [
      partner,
      { key: 'transaction_date', label: t('rep.col.date'), type: 'date', initial: today() },
      { key: 'amount', label: t('ops.amount'), type: 'amount' },
      ...(type === 'payment' ? [{ key: 'payment_account_id', label: t('accounts.paymentAccount'), type: 'account' as const }] : []),
    ],
  });
  const list = (rows: Record<string, unknown>[] | undefined, kind: 'capital' | 'current') => (
    rows && rows.length > 0 ? (
      <ListGroup>
        {rows.map((row) => <ListItem key={String(row.id)} icon="partner" title={textOf(row, 'name')} onPress={go(`/(app)/accounts/statement/${kind}/${String(row.id)}`)} />)}
      </ListGroup>
    ) : <AppText muted>{t('ledger.none')}</AppText>
  );
  return (
    <AppScreen art="partners" scroll header={header}>
      <InfoNote text={t('pt.independent')} />
      <SectionHeader title={t('pt.capitalAccounts')} />
      {list(capital.data, 'capital')}
      {manage ? <AppButton label={t('pt.capitalEntry')} onPress={go('/(app)/accounts/entry?kind=capital')} /> : null}
      <SectionHeader title={t('pt.currentAccounts')} />
      {list(current.data, 'current')}
      {manage ? (
        <View style={{ gap: space.sm }}>
          <AppButton label={t('pt.currentPayment')} variant="secondary" onPress={() => setAction(money(t('pt.currentPayment'), 'payment'))} />
          <AppButton label={t('pt.currentOpening')} variant="secondary" onPress={() => setAction(money(t('pt.currentOpening'), 'opening'))} />
        </View>
      ) : null}
      <SectionHeader title={t('rep.title')} />
      <ListGroup>
        {(['partners', 'investments', 'profit_sharing'] as const).map((type) => <ListItem key={type} icon="analytics" title={t(`rep.type.${type}`)} onPress={go(`/(app)/accounts/report/${type}`)} />)}
        <ListItem icon="vehicles" title={t('accounts.acquisitions')} onPress={go('/(app)/accounts/acquisitions')} />
        <ListItem icon="remuneration" title={t('pt.schemes')} onPress={go('/(app)/accounts/distribution')} />
      </ListGroup>
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={() => current.refetch()} />
    </AppScreen>
  );
}

/** Vehicle investment records. They are kept as entered and are not capitalized into assets. */
export function InvestmentsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { allowed, manage, key, names } = useCapital();
  const [action, setAction] = useState<SheetAction | null>(null);
  const rows = useQuery({ queryKey: key('accounting-list', 'acquisitions'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/vehicle-acquisitions', 'vehicle_acquisitions', signal) });
  const header = { title: t('accounts.acquisitions'), fallback: '/(app)/accounts' as const, icon: 'vehicles' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const vehicles = names('vehicles');
  return (
    <AppScreen scroll header={header}>
      <InfoNote text={t('accounts.capitalizeBlocked')} />
      {rows.data?.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {(rows.data ?? []).map((row) => (
        <AppCard key={String(row.id)}>
          <FactRows facts={[
            { label: t('accounts.vehicle'), value: vehicles.find((item) => item.id === String(row.vehicle_id))?.label ?? `#${String(row.vehicle_id)}` },
            { label: t('rep.col.date'), value: readableDate(textOf(row, 'acquisition_date'), locale) },
            { label: t('rep.col.investment_basis'), value: formatInr(textOf(row, 'investment_basis_amount')) },
            ...(textOf(row, 'purchase_price_amount') ? [{ label: t('pt.purchase'), value: formatInr(textOf(row, 'purchase_price_amount')) }] : []),
            ...(textOf(row, 'other_costs_amount') ? [{ label: t('pt.otherCosts'), value: formatInr(textOf(row, 'other_costs_amount')) }] : []),
            ...(textOf(row, 'source_reference') ? [{ label: t('rep.col.reference'), value: textOf(row, 'source_reference') }] : []),
          ]} />
          <AppButton label={t('pt.viewInvestment')} variant="ghost" onPress={() => router.push(`/(app)/accounts/acquisition/${String(row.id)}` as '/(app)/accounts')} />
        </AppCard>
      ))}
      {manage ? (
        <AppButton label={t('pt.recordInvestment')} onPress={() => setAction({
          title: t('pt.recordInvestment'), path: '/accounting/vehicle-acquisitions', note: t('accounts.capitalizeBlocked'),
          fields: [
            { key: 'vehicle_id', label: t('accounts.vehicle'), type: 'choice', options: vehicles },
            { key: 'acquisition_date', label: t('rep.col.date'), type: 'date', initial: today() },
            { key: 'investment_basis_amount', label: t('rep.col.investment_basis'), type: 'amount' },
            { key: 'purchase_price_amount', label: t('pt.purchase'), type: 'amount', optional: true },
            { key: 'other_costs_amount', label: t('pt.otherCosts'), type: 'amount', optional: true },
            { key: 'source_reference', label: t('rep.col.reference'), type: 'text', optional: true },
          ],
        })} />
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={() => rows.refetch()} />
    </AppScreen>
  );
}

/** One investment record as it was entered. Nothing here is capitalized or changed. */
export function InvestmentScreen({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { allowed, key, names } = useCapital();
  const found = useQuery({ queryKey: key('accounting-list', 'acquisition', String(id)), enabled: allowed, retry: false, queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/vehicle-acquisitions/${id}`, signal)).vehicle_acquisition) });
  const row = found.data ?? undefined;
  const vehicle = row ? names('vehicles').find((item) => item.id === String(row.vehicle_id))?.label ?? `#${String(row.vehicle_id)}` : undefined;
  const header = { title: t('pt.viewInvestment'), subtitle: vehicle, fallback: '/(app)/accounts/acquisitions' as '/(app)/accounts', icon: 'vehicles' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const amount = (field: string, label: string) => (textOf(row ?? {}, field) ? [{ label, value: formatInr(textOf(row!, field)) }] : []);
  const text = (field: string, label: string) => (textOf(row ?? {}, field) ? [{ label, value: textOf(row!, field) }] : []);
  return (
    <AppScreen scroll header={header}>
      <InfoNote text={t('accounts.capitalizeBlocked')} />
      {found.isLoading ? <SkeletonLoader variant="detail" /> : null}
      {found.isError ? <ErrorState onRetry={() => { void found.refetch(); }} /> : null}
      {row ? (
        <AppCard>
          <FactRows facts={[
            { label: t('rep.col.date'), value: readableDate(textOf(row, 'acquisition_date'), locale) },
            ...amount('investment_basis_amount', t('rep.col.investment_basis')),
            ...amount('purchase_price_amount', t('pt.purchase')),
            ...amount('other_costs_amount', t('pt.otherCosts')),
            { label: t('pt.assetValue'), value: textOf(row, 'capitalized_amount') ? formatInr(textOf(row, 'capitalized_amount')) : t('pt.notCapitalized') },
            ...text('source_reference', t('rep.col.reference')),
            ...text('notes', t('ops.notes')),
          ]} />
        </AppCard>
      ) : null}
    </AppScreen>
  );
}
