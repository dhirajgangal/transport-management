import { useState } from 'react';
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
import { loadObject, loadRows, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { RecordPicker } from '@/features/accounting/RecordPicker';
import { canManageTrips, textOf } from '@/features/operations/contract';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { useSavedSubmission } from '@/features/shared/savedSubmission';
import { SubmissionPanel } from '@/features/shared/SubmissionPanel';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatInr } from '@/utils/money';
import { space } from '@/theme/tokens';

const positive = (value: string) => /[1-9]/.test(value) && !value.startsWith('-');
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());

/** Advance given, approved expenses, and the money still owed either way for one trip. */
export function SettlementScreen({ initialTripId = '' }: { initialTripId?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const [tripId, setTripId] = useState(initialTripId);
  const [action, setAction] = useState<SheetAction | null>(null);
  const allowed = authenticated && hasPermission(permissions, 'trips.commercial.read');
  const scope = `settlement.${tripId || 'none'}`;
  const unconfirmed = useSavedSubmission(scope);
  const settlement = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'advance-settlement', tripId),
    enabled: allowed && tripId !== '',
    queryFn: async ({ signal }) => recordOf((await loadObject(`/trips/${tripId}/advance-settlement`, signal)).advance_settlement),
    retry: false,
  });
  const advances = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-advances', tripId),
    enabled: allowed && tripId !== '',
    queryFn: ({ signal }) => loadRows(`/trips/${tripId}/advances`, 'advances', signal),
    retry: false,
  });
  const header = { title: t('accounts.settlement'), fallback: '/(app)/accounts' as const, icon: 'settlement' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const row = settlement.isError ? null : settlement.data;
  const value = (key: string) => textOf(row ?? {}, key);
  const posted = value('posting_status') === 'posted';
  const mayBook = hasPermission(permissions, 'driver_advances.manage', 'accounting.manage');
  const mayPost = hasPermission(permissions, 'driver_settlements.manage', 'accounting.manage');
  const unbooked = (advances.data ?? []).filter((advance) => textOf(advance, 'posting_status') !== 'posted'
    && !['reversed', 'cancelled'].includes(textOf(advance, 'status')));
  const pending = positive(value('pending_expense_amount'));
  const unused = value('unused_advance_amount');
  const payable = value('reimbursement_payable_amount');
  const owed = value('outstanding_amount');
  const settlementId = value('settlement_id');
  const account = { key: 'payment_account_id', label: t('accounts.paymentAccount'), type: 'account' as const };
  const dated = (key: string, label: string) => ({ key, label, type: 'date' as const, initial: today() });
  const open = (next: SheetAction) => setAction({ ...next, saved: scope });
  const refresh = async () => {
    for (const name of ['advance-settlement', 'trip-settlement', 'trip-advances', 'trip-report', 'accounting-list']) {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  return (
    <AppScreen art="settlement" scroll header={header}>
      <InfoNote text={t('ops.notExpense')} />
      <AppCard>
        <RecordPicker source="trip" label={t('accounts.pick.trip')} value={tripId} onChange={setTripId} />
      </AppCard>
      {settlement.isLoading ? <SkeletonLoader rows={2} /> : null}
      {settlement.isError ? <ErrorState onRetry={() => { void settlement.refetch(); }} /> : null}
      {row ? (
        <>
          <AppCard style={{ gap: space.md }}>
            <StatusBadge label={t(posted ? 'settle.posted' : 'settle.notPosted')} tone={posted ? 'success' : 'neutral'} />
            <FactRows
              facts={[
                { label: t('ops.advanceTotal'), value: formatInr(value('total_advance_amount')) },
                { label: t('expenseState.approvedTotal'), value: formatInr(value('total_actual_expense_amount')) },
                { label: t('expenseState.pendingTotal'), value: formatInr(value('pending_expense_amount')) },
                { label: t('expenseState.rejectedTotal'), value: formatInr(value('rejected_expense_amount')) },
                { label: t('settle.used'), value: formatInr(value('utilized_amount')) },
                { label: t('settle.returned'), value: formatInr(value('returned_amount')) },
                { label: t('settle.unused'), value: formatInr(unused) },
                { label: t('ops.reimbursable'), value: formatInr(payable) },
                { label: t('ops.recoverable'), value: formatInr(owed) },
              ]}
            />
          </AppCard>
          {pending ? <InfoNote text={t('settle.pendingBlocks')} /> : null}
          {unconfirmed ? <SubmissionPanel scope={scope} record={unconfirmed} onDone={refresh} /> : null}
          {unconfirmed === null ? (
            <>
          {!posted && mayBook && unbooked.length > 0 ? (
            <AppCard style={{ gap: space.md }}>
              <SectionHeader title={t('settle.bookTitle')} subtitle={t('settle.bookNote')} />
              {unbooked.map((advance) => (
                <AppButton
                  key={String(advance.id)}
                  variant="secondary"
                  label={`${t('settle.book')} ${formatInr(textOf(advance, 'amount'))}`}
                  onPress={() => open({ title: t('settle.book'), path: `/accounting/trip-advances/${String(advance.id)}/post`, fields: [account], note: formatInr(textOf(advance, 'amount')) })}
                />
              ))}
            </AppCard>
          ) : null}
          {(!posted || mayPost) && canManageTrips(permissions) && positive(unused) ? (
            <AppButton label={t('settle.recordReturn')} variant="secondary" onPress={() => open({
              title: t('settle.recordReturn'), path: `/trips/${tripId}/advance-returns`, note: t('settle.returnNote'),
              // After posting, the return goes straight to the books and needs the receiving account.
              fields: [{ key: 'amount', label: t('ops.amount'), type: 'amount', initial: unused }, dated('event_date', t('ops.entryDate')), ...(posted ? [account] : [])],
            })} />
          ) : null}
          {!posted && mayPost && !pending && unbooked.length === 0 && (positive(value('total_advance_amount')) || positive(value('total_actual_expense_amount'))) ? (
            <AppButton label={t('settle.post')} onPress={() => open({
              title: t('settle.post'), path: `/accounting/trips/${tripId}/advance-settlements/post`, note: t('settle.postNote'),
              // The account is only used when money came back from the driver.
              fields: [dated('settlement_date', t('settle.date')), ...(positive(value('returned_amount')) ? [account] : [])],
            })} />
          ) : null}
          {posted && mayPost && settlementId && positive(payable) && positive(owed) ? (
            <AppButton label={t('settle.reimburse')} onPress={() => open({
              title: t('settle.reimburse'), path: `/accounting/driver-advance-settlements/${settlementId}/reimbursement-payments`,
              fields: [{ key: 'amount', label: t('ops.amount'), type: 'amount', initial: owed }, dated('payment_date', t('ops.entryDate')), account],
            })} />
          ) : null}
          {posted && mayPost && settlementId ? (
            <AppButton label={t('settle.reverse')} variant="danger" onPress={() => open({
              title: t('settle.reverse'), path: `/accounting/driver-advance-settlements/${settlementId}/reverse`, note: t('settle.reverseNote'), danger: true,
              fields: [{ key: 'reason', label: t('ops.reason'), type: 'text' }, dated('reversal_date', t('ops.entryDate'))],
            })} />
          ) : null}
            </>
          ) : null}
          {!mayPost ? <AppText muted>{t('settle.ownerPosts')}</AppText> : null}
        </>
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={refresh} />
    </AppScreen>
  );
}
