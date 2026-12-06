import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { ActionSheet, type ActionField, type SheetAction } from '@/features/shared/ActionSheet';
import { useSavedSubmission } from '@/features/shared/savedSubmission';
import { SubmissionPanel } from '@/features/shared/SubmissionPanel';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;

const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
const positive = (value: string) => /[1-9]/.test(value) && !value.startsWith('-');
const rowsOf = (value: unknown): Row[] => (Array.isArray(value) ? (value as Row[]) : []);
const money = (value: string) => (value ? formatInr(value) : '');

/** Loads one borrowing record and holds its money actions and any unconfirmed entry. */
function useBorrowing(scope: string, path: string, read: string, manage: string) {
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && hasPermission(permissions, read, manage, 'accounting.manage');
  const detail = useQuery({
    queryKey: tenantKey({ userId, companyId }, scope),
    enabled: allowed,
    queryFn: ({ signal }) => loadObject(path, signal),
    retry: false,
  });
  const unconfirmed = useSavedSubmission(scope);
  const [action, setAction] = useState<SheetAction | null>(null);
  const refresh = async () => {
    for (const name of [scope, 'accounting-list', 'payment-accounts']) {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  return {
    allowed,
    detail,
    unconfirmed,
    action,
    refresh,
    // Nothing new is offered until the device says there is no unconfirmed entry.
    mayEnter: unconfirmed === null && hasPermission(permissions, manage, 'accounting.manage'),
    open: (next: SheetAction) => setAction({ ...next, saved: scope }),
    close: () => setAction(null),
  };
}

function useFields() {
  const { t } = useTranslation();
  return {
    amount: (initial?: string): ActionField => ({ key: 'amount', label: t('ops.amount'), type: 'amount', initial }),
    date: (key: string): ActionField => ({ key, label: t('ops.entryDate'), type: 'date', initial: today() }),
    account: (optional?: boolean): ActionField => ({ key: 'payment_account_id', label: t('accounts.paymentAccount'), type: 'account', optional }),
    part: (key: string, label: string, optional: boolean): ActionField => ({ key, label, type: 'amount', optional }),
  };
}

export function LoanScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const loan = useBorrowing(`loan.${id}`, `/accounting/vehicle-loans/${id}`, 'loans.read', 'loans.manage');
  const field = useFields();
  const header = { title: t('accounts.loans'), fallback: '/(app)/accounts/loans' as const, icon: 'loan' as const };
  if (!loan.allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const row = recordOf(loan.detail.data?.vehicle_loan);
  const value = (key: string) => textOf(row ?? {}, key);
  const payments = rowsOf(loan.detail.data?.payments);
  const outstanding = value('outstanding_principal');
  const path = `/accounting/vehicle-loans/${id}`;
  const split = (optional: boolean) => [
    field.part('principal_amount', t('loan.principal'), optional),
    field.part('interest_amount', t('loan.interest'), optional),
    field.part('fee_amount', t('loan.fee'), true),
  ];
  return (
    <AppScreen art="loans" scroll header={header}>
      {loan.detail.isLoading ? <SkeletonLoader rows={3} /> : null}
      {loan.detail.isError ? <ErrorState onRetry={() => { void loan.detail.refetch(); }} /> : null}
      {row ? (
        <>
          <AppCard style={{ gap: space.md }}>
            <FactRows facts={[
              { label: t('loan.lender'), value: value('lender_name') },
              { label: t('loan.original'), value: money(value('original_principal')) },
              { label: t('loan.outstanding'), value: money(outstanding) },
              { label: t('loan.emi'), value: money(value('emi_amount')) },
            ]} />
          </AppCard>
          {loan.unconfirmed ? <SubmissionPanel scope={`loan.${id}`} record={loan.unconfirmed} onDone={loan.refresh} /> : null}
          {loan.mayEnter && positive(outstanding) ? (
            <AppButton label={t('loan.payEmi')} onPress={() => loan.open({
              title: t('loan.payEmi'), path: `${path}/payments`, note: t('loan.emiSplitNote'),
              fields: [field.amount(value('emi_amount') || undefined), field.date('payment_date'), field.account(), ...split(true)],
            })} />
          ) : null}
          {loan.mayEnter && !payments.some((payment) => textOf(payment, 'kind') === 'disbursement') ? (
            <AppButton label={t('loan.disburse')} variant="secondary" onPress={() => loan.open({
              title: t('loan.disburse'), path: `${path}/disburse`,
              fields: [field.amount(value('original_principal')), field.date('payment_date'), field.account()],
            })} />
          ) : null}
          <SectionHeader title={t('loan.history')} />
          {payments.length === 0 ? <AppText muted>{t('loan.none')}</AppText> : null}
          {[...payments].reverse().map((payment) => {
            const pending = textOf(payment, 'breakdown_status') === 'pending';
            const received = textOf(payment, 'kind') === 'disbursement';
            return (
              <AppCard key={String(payment.id)} style={{ gap: space.sm }}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
                  <AppText weight="semibold">{`${t(received ? 'loan.disbursement' : 'loan.payment')} · ${readableDate(textOf(payment, 'payment_date'), locale)}`}</AppText>
                  <AppText weight="bold" tabular>{money(textOf(payment, 'amount'))}</AppText>
                </View>
                {pending ? <StatusBadge label={t('loan.pending')} tone="warning" /> : null}
                {!pending && !received ? (
                  <FactRows facts={[
                    { label: t('loan.principal'), value: money(textOf(payment, 'principal_amount')) },
                    { label: t('loan.interest'), value: money(textOf(payment, 'interest_amount')) },
                  ]} />
                ) : null}
                {pending && loan.mayEnter ? (
                  <AppButton label={t('loan.classify')} variant="secondary" onPress={() => loan.open({
                    title: t('loan.classify'), path: `/accounting/loan-payments/${String(payment.id)}/classify`,
                    note: `${money(textOf(payment, 'amount'))}. ${t('loan.emiSplitNote')}`,
                    fields: [...split(false), field.account(true)],
                  })} />
                ) : null}
              </AppCard>
            );
          })}
        </>
      ) : null}
      <ActionSheet action={loan.action} onClose={loan.close} onDone={loan.refresh} />
    </AppScreen>
  );
}

export function CashCreditScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const credit = useBorrowing(`cash-credit.${id}`, `/accounting/cash-credit-facilities/${id}`, 'cash_credit.read', 'cash_credit.manage');
  const field = useFields();
  const header = { title: t('accounts.cashCredit'), fallback: '/(app)/accounts/cash-credit' as const, icon: 'cash-credit' as const };
  if (!credit.allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const row = recordOf(credit.detail.data?.cash_credit_facility);
  const value = (key: string) => textOf(row ?? {}, key);
  const transactions = rowsOf(credit.detail.data?.transactions);
  const used = value('outstanding_utilized');
  const path = `/accounting/cash-credit-facilities/${id}`;
  const dated = [field.amount(), field.date('transaction_date')];
  return (
    <AppScreen art="cashCredit" scroll header={header}>
      <InfoNote text={t('credit.note')} />
      {credit.detail.isLoading ? <SkeletonLoader rows={3} /> : null}
      {credit.detail.isError ? <ErrorState onRetry={() => { void credit.detail.refetch(); }} /> : null}
      {row ? (
        <>
          <AppCard style={{ gap: space.md }}>
            <FactRows facts={[
              { label: t('accounts.name'), value: value('name') },
              { label: t('loan.lender'), value: value('lender_name') },
              { label: t('credit.limit'), value: money(value('credit_limit')) },
              { label: t('credit.used'), value: money(used) },
              { label: t('credit.available'), value: money(value('available_credit')) },
            ]} />
          </AppCard>
          {credit.unconfirmed ? <SubmissionPanel scope={`cash-credit.${id}`} record={credit.unconfirmed} onDone={credit.refresh} /> : null}
          {credit.mayEnter ? (
            <>
              <AppButton label={t('credit.draw')} onPress={() => credit.open({ title: t('credit.draw'), path: `${path}/drawdowns`, fields: [...dated, field.account()] })} />
              {positive(used) ? (
                <AppButton label={t('credit.repay')} variant="secondary" onPress={() => credit.open({ title: t('credit.repay'), path: `${path}/principal-repayments`, note: t('credit.note'), fields: [...dated, field.account()] })} />
              ) : null}
              <AppButton label={t('credit.payInterest')} variant="secondary" onPress={() => credit.open({
                title: t('credit.payInterest'), path: `${path}/interest-charges`, note: t('credit.note'),
                fields: [
                  ...dated,
                  { key: 'settlement_mode', label: t('credit.mode'), type: 'choice', initial: 'pay_cash', options: [{ id: 'pay_cash', label: t('credit.payCash') }, { id: 'charge_to_facility', label: t('credit.charge') }] },
                  // Needed only when interest is paid from an account; the server checks it.
                  field.account(true),
                ],
              })} />
            </>
          ) : null}
          <SectionHeader title={t('credit.statement')} />
          {transactions.length === 0 ? <AppText muted>{t('loan.none')}</AppText> : null}
          {[...transactions].reverse().map((entry) => (
            <AppCard key={String(entry.id)}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
                <AppText weight="semibold" style={{ flex: 1 }}>{`${t(`credit.${textOf(entry, 'type')}`)} · ${readableDate(textOf(entry, 'date'), locale)}`}</AppText>
                <AppText weight="bold" tabular>{money(textOf(entry, 'amount'))}</AppText>
              </View>
            </AppCard>
          ))}
        </>
      ) : null}
      <ActionSheet action={credit.action} onClose={credit.close} onDone={credit.refresh} />
    </AppScreen>
  );
}
