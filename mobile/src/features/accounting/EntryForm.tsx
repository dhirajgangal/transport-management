import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { showSuccess } from '@/components/Toast';
import { AppScreen } from '@/components/AppScreen';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { allocationDecision, fixedExpensePostingOffered } from '@/features/accounting/contract';
import { postSettlement } from '@/features/accounting/settlementRequest';
import { sendNewTransfer, transferInputProblem } from '@/features/accounting/pendingTransfer';
import { SavedTransferPanel } from '@/features/accounting/SavedTransferPanel';
import { useSavedTransfer } from '@/features/accounting/useSavedTransfer';
import { accrueCompensation, compensationAccrualScope } from '@/features/accounting/guardedActions';
import { useMutationGuard } from '@/session/useMutationGuard';
import { loadRows } from '@/features/accounting/accountingApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

export type EntryKind = 'receipt' | 'payment' | 'loan' | 'cash-credit' | 'capital' | 'fixed' | 'fastag' | 'recharge' | 'toll' | 'compensation' | 'transfer' | 'emi' | 'salary-pay' | 'drawdown' | 'repay' | 'interest' | 'aggregate' | 'refund';

export function EntryForm({ kind, accountId }: { kind: EntryKind; accountId?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const allowed = authenticated && allowedFor(kind, permissions);
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: allowed,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const payments = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'payment-accounts'),
    enabled: allowed,
    queryFn: ({ signal }) => loadRows('/accounting/payment-accounts', 'payment_accounts', signal),
    retry: false,
  });
  const [partyId, setPartyId] = useState('');
  const [pumpId, setPumpId] = useState('');
  const [vehicleId, setVehicleId] = useState('');
  const [paymentAccountId, setPaymentAccountId] = useState('');
  const [toAccountId, setToAccountId] = useState('');
  const [partnerId, setPartnerId] = useState('');
  const [name, setName] = useState('');
  const [lender, setLender] = useState('');
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState('');
  const [tripId, setTripId] = useState('');
  const [allocationId, setAllocationId] = useState('');
  const [allocationAmount, setAllocationAmount] = useState('');
  const [capitalType, setCapitalType] = useState('contribution');
  const [granularity, setGranularity] = useState('trip_aggregate');
  const [refundOf, setRefundOf] = useState('toll');
  const [targetId, setTargetId] = useState(accountId ?? '');
  const [notice, setNotice] = useState('');
  const accrual = useMutationGuard(compensationAccrualScope, t('error.body'));
  const settlement = useMutationGuard('settlement-' + kind, t('error.body'));
  const [confirming, setConfirming] = useState(false);
  const recovery = useSavedTransfer(kind === 'transfer' && allowed);
  // While a first send is in flight the form stays; afterwards an unconfirmed record replaces it.
  const [sendingNew, setSendingNew] = useState(false);
  const [info, setInfo] = useState('');
  // An unconfirmed transfer is already saved on the device, so leaving that view loses nothing.
  const showingSaved = kind === 'transfer' && !sendingNew && recovery.saved.state !== 'none';
  const guard = useUnsavedGuard(
    !showingSaved && (targetId !== (accountId ?? '')
      || [partyId, pumpId, vehicleId, paymentAccountId, toAccountId, partnerId, name, lender, amount, date, allocationId, allocationAmount].some((value) => value !== '')),
  );
  const [submitOperation, startNewOperation] = useOperationRequest();
  const entries = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'compensation-entries', tripId),
    enabled: kind === 'compensation' && tripId.trim() !== '',
    queryFn: ({ signal }) => loadRows(`/trips/${tripId.trim()}/compensation-entries`, 'compensation_entries', signal),
    retry: false,
  });
  const save = useMutation({
    mutationFn: async () => {
      const body: Record<string, string> = {};
      if (kind === 'loan') {
        return api.request({ method: 'POST', path: '/accounting/vehicle-loans', body: { vehicle_id: Number(vehicleId), lender_name: lender.trim(), start_date: date.trim(), original_principal: amount.trim(), terms_complete: false } });
      }
      if (kind === 'cash-credit') {
        return api.request({ method: 'POST', path: '/accounting/cash-credit-facilities', body: { name: name.trim(), lender_name: lender.trim(), credit_limit: amount.trim() } });
      }
      if (kind === 'capital') {
        Object.assign(body, { partner_id: partnerId, transaction_type: capitalType, transaction_date: date.trim(), amount: amount.trim() });
        if (paymentAccountId) body.payment_account_id = paymentAccountId;
        return submitOperation({ method: 'POST', path: '/accounting/capital-transactions', body });
      }
      if (kind === 'fixed') {
        Object.assign(body, { vehicle_id: vehicleId, expense_code: name.trim(), expense_date: date.trim(), amount: amount.trim() });
        return submitOperation({ method: 'POST', path: '/accounting/vehicle-fixed-expenses/enter', body });
      }
      if (kind === 'fastag') {
        return api.request({ method: 'POST', path: '/accounting/fastag-accounts', body: { name: name.trim(), provider_name: 'Manual', ...(vehicleId ? { vehicle_id: Number(vehicleId) } : {}) } });
      }
      if (kind === 'recharge') {
        Object.assign(body, { amount: amount.trim(), transaction_date: date.trim(), payment_account_id: paymentAccountId });
        return submitOperation({ method: 'POST', path: `/accounting/fastag-accounts/${accountId}/recharges`, body });
      }
      if (kind === 'emi') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/vehicle-loans/${targetId.trim()}/payments`,
          body: { amount: amount.trim(), payment_date: date.trim(), ...(paymentAccountId ? { payment_account_id: Number(paymentAccountId) } : {}) },
        });
      }
      if (kind === 'salary-pay') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/driver-compensation-entries/${targetId.trim()}/payments`,
          body: { payment_account_id: Number(paymentAccountId), payment_date: date.trim(), ...(amount.trim() ? { amount: amount.trim() } : {}) },
        });
      }
      if (kind === 'drawdown' || kind === 'repay') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/cash-credit-facilities/${targetId.trim()}/${kind === 'drawdown' ? 'drawdowns' : 'principal-repayments'}`,
          body: { amount: amount.trim(), transaction_date: date.trim(), payment_account_id: Number(paymentAccountId) },
        });
      }
      if (kind === 'interest') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/cash-credit-facilities/${targetId.trim()}/interest-charges`,
          body: {
            amount: amount.trim(),
            transaction_date: date.trim(),
            settlement_mode: paymentAccountId ? 'pay_cash' : 'charge_to_facility',
            ...(paymentAccountId ? { payment_account_id: Number(paymentAccountId) } : {}),
          },
        });
      }
      if (kind === 'aggregate') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/fastag-accounts/${targetId.trim()}/aggregate-tolls`,
          body: { granularity, funding_source: 'wallet', amount: amount.trim(), transaction_date: date.trim(), ...(tripId.trim() ? { trip_id: Number(tripId) } : {}) },
        });
      }
      if (kind === 'refund') {
        return submitOperation({
          method: 'POST',
          path: `/accounting/fastag-accounts/${targetId.trim()}/refunds`,
          body: { amount: amount.trim(), transaction_date: date.trim(), refund_of: refundOf },
        });
      }
      if (kind !== 'toll') {
        throw new Error('unsupported_entry');
      }
      Object.assign(body, { amount: amount.trim(), transaction_date: date.trim() });
      if (tripId.trim()) body.trip_id = tripId.trim();
      return submitOperation({ method: 'POST', path: `/accounting/fastag-accounts/${targetId.trim()}/toll-transactions`, body });
    },
    onSuccess: async () => {
      startNewOperation();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  if (!allowed) {
    return <AppScreen header={{ title: t(`accounts.form.${kind}`), fallback: '/(app)/accounts', icon: 'reports' }}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const paymentChoices = (payments.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }));
  const refreshAccounting = () => {
    void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
  };
  const posted = () => {
    refreshAccounting();
    showSuccess(t('common.saved'));
    guard.leave(() => router.back());
  };
  // A resolved transfer starts the form empty, so it cannot be saved again with one tap.
  const clearTransfer = () => {
    setPaymentAccountId('');
    setToAccountId('');
    setAmount('');
    setDate('');
  };
  const transferPosted = () => {
    clearTransfer();
    posted();
  };
  if (showingSaved) {
    return (
      <AppScreen scroll header={{ title: t('accounts.form.transfer'), fallback: '/(app)/accounts', icon: 'reports' }}>
        {settlement.error || notice ? <AppText style={{ color: colors.error }}>{settlement.error ?? notice}</AppText> : null}
        {info ? <AppText>{info}</AppText> : null}
        <SavedTransferPanel
          saved={recovery.saved}
          guard={settlement}
          accountName={(id) => paymentChoices.find((choice) => choice.id === String(id))?.label ?? `#${id}`}
          refusedOffline={() => {
            const refused = mutationRefusedOffline(online);
            setNotice(refused ? t('ops.offline') : '');
            return refused;
          }}
          onRetry={recovery.retry}
          onInfo={setInfo}
          onSent={transferPosted}
          onResolved={() => {
            clearTransfer();
            refreshAccounting();
          }}
        />
      </AppScreen>
    );
  }
  return (
    <AppScreen scroll header={{ title: t(`accounts.form.${kind}`), fallback: '/(app)/accounts', icon: 'reports' }}>
      {kind === 'fixed' && !fixedExpensePostingOffered() ? <AppText muted>{t('accounts.fixedNotPosted')}</AppText> : null}
      {kind === 'cash-credit' || kind === 'interest' ? <AppText muted>{t('accounts.interestBlocked')}</AppText> : null}
      {kind === 'emi' ? <AppText muted>{t('accounts.emiNote')}</AppText> : null}
      {kind === 'aggregate' ? <AppText muted>{t('accounts.aggregateNote')}</AppText> : null}
      {kind === 'refund' ? <AppText muted>{t('accounts.refundNote')}</AppText> : null}
      {kind === 'capital' ? <AppText muted>{t('accounts.distributionBlocked')}</AppText> : null}
      {classified && !shouldEndSession(classified) ? <AppText style={{ color: colors.error }}>{classified.message}</AppText> : null}
      {settlement.error || accrual.error || notice ? <AppText style={{ color: colors.error }}>{settlement.error ?? accrual.error ?? notice}</AppText> : null}
      {info ? <AppText>{info}</AppText> : null}
      {kind === 'receipt' ? <ChoiceChips value={partyId} onChange={setPartyId} options={(options.data?.parties ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'payment' ? <ChoiceChips value={pumpId} onChange={setPumpId} options={(options.data?.fuel_pumps ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'capital' ? <ChoiceChips value={partnerId} onChange={setPartnerId} options={(options.data?.partners ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'capital' ? <ChoiceChips value={capitalType} onChange={setCapitalType} options={[{ id: 'contribution', label: t('accounts.contribution') }, { id: 'withdrawal', label: t('accounts.withdrawal') }]} /> : null}
      {(kind === 'loan' || kind === 'fixed' || kind === 'fastag') ? <ChoiceChips value={vehicleId} onChange={setVehicleId} options={(options.data?.vehicles ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {(['emi', 'salary-pay', 'drawdown', 'repay', 'interest', 'aggregate', 'refund', 'toll', 'recharge'] as EntryKind[]).includes(kind) ? <AppInput label={t('accounts.targetId')} value={targetId} onChangeText={setTargetId} keyboardType="number-pad" /> : null}
      {(kind === 'receipt' || kind === 'payment' || kind === 'recharge' || kind === 'capital' || kind === 'emi' || kind === 'salary-pay' || kind === 'drawdown' || kind === 'repay' || kind === 'interest') ? <ChoiceChips value={paymentAccountId} onChange={setPaymentAccountId} options={paymentChoices} /> : null}
      {kind === 'transfer' ? (
        <View style={{ gap: 8 }}>
          <AppText weight="semibold">{t('accounts.transferFrom')}</AppText>
          <ChoiceChips group={t('accounts.transferFrom')} value={paymentAccountId} onChange={setPaymentAccountId} options={paymentChoices} />
          <AppText weight="semibold">{t('accounts.transferTo')}</AppText>
          <ChoiceChips group={t('accounts.transferTo')} value={toAccountId} onChange={setToAccountId} options={paymentChoices} />
        </View>
      ) : null}
      {(kind === 'cash-credit' || kind === 'fastag' || kind === 'fixed') ? <AppInput label={t('accounts.name')} value={name} onChangeText={setName} /> : null}
      {(kind === 'loan' || kind === 'cash-credit') ? <AppInput label={t('accounts.lender')} value={lender} onChangeText={setLender} /> : null}
      {(kind === 'receipt' || kind === 'payment') ? <AppInput label={t('accounts.allocationId')} value={allocationId} onChangeText={setAllocationId} keyboardType="number-pad" /> : null}
      {(kind === 'receipt' || kind === 'payment') ? <AppInput label={t('accounts.allocationAmount')} value={allocationAmount} onChangeText={setAllocationAmount} keyboardType="decimal-pad" /> : null}
      {kind === 'loan' ? <AppText muted>{t('accounts.emiNote')}</AppText> : null}
      {kind !== 'fastag' && kind !== 'compensation' ? <AppInput label={t('ops.amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" /> : null}
      {kind !== 'fastag' && kind !== 'compensation' ? <AppInput label={t('ops.entryDate')} value={date} onChangeText={setDate} placeholder={t('ops.dateHint')} autoCapitalize="none" /> : null}
      {kind === 'toll' || kind === 'aggregate' ? <AppInput label={t('ops.tripsTitle')} value={tripId} onChangeText={setTripId} keyboardType="number-pad" /> : null}
      {kind === 'aggregate' ? <ChoiceChips value={granularity} onChange={setGranularity} options={[{ id: 'trip_aggregate', label: t('accounts.tripAggregate') }, { id: 'daily_aggregate', label: t('accounts.dailyAggregate') }]} /> : null}
      {kind === 'refund' ? <ChoiceChips value={refundOf} onChange={setRefundOf} options={[{ id: 'toll', label: t('accounts.form.toll') }, { id: 'recharge', label: t('accounts.form.recharge') }]} /> : null}
      {kind === 'compensation' ? (
        <View style={{ gap: 8 }}>
          <AppInput label={t('ops.tripsTitle')} value={tripId} onChangeText={setTripId} keyboardType="number-pad" />
          {(entries.data ?? []).map((row) => (
            <View key={String(row.id)} style={{ gap: 4 }}>
              <AppText>{textOf(row, 'days')} × {formatInr(textOf(row, 'rate_snapshot'))} = {formatInr(textOf(row, 'amount'))}</AppText>
              {permissions.includes('driver_compensation.manage') ? (
                <AppButton label={t(accrual.submitting ? 'common.loading' : 'accounts.accrue')} variant="secondary" disabled={accrual.submitting} accessibilityState={{ busy: accrual.submitting }} onPress={() => {
                  if (mutationRefusedOffline(online)) {
                    setNotice(t('ops.offline'));
                    return;
                  }
                  void accrual.submit(() => {
                    setNotice('');
                    return accrueCompensation(String(row.id));
                  }, () => setNotice(t('accounts.accrued')));
                }} />
              ) : null}
            </View>
          ))}
        </View>
      ) : (
        <AppButton label={t('ops.save')} disabled={save.isPending || settlement.submitting} accessibilityState={{ busy: settlement.submitting || save.isPending }} onPress={() => {
          if (mutationRefusedOffline(online)) {
            setNotice(t('ops.offline'));
            return;
          }
          if ((kind === 'receipt' || kind === 'payment') && allocationDecision(allocationId, allocationAmount).status === 'incomplete') {
            setNotice(t('accounts.allocationIncomplete'));
            return;
          }
          if (kind === 'transfer') {
            const problem = transferInputProblem({ fromAccountId: paymentAccountId, toAccountId, amount, date });
            setNotice(problem ? t(problem) : '');
            setInfo('');
            if (problem) return;
          }
          setConfirming(true);
        }} />
      )}
      <ConfirmationDialog
        visible={confirming}
        title={t('accounts.confirmTitle')}
        body={`${amount.trim()} ${date.trim()}`.trim() || t('accounts.confirmBody')}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          if (kind === 'transfer') {
            setNotice('');
            setSendingNew(true);
            void settlement.submit(() => sendNewTransfer({ fromAccountId: paymentAccountId, toAccountId, amount, date }), (outcome) => {
              if (outcome === 'posted') {
                transferPosted();
                return;
              }
              clearTransfer();
              refreshAccounting();
              setInfo(t('accounts.transferCancelled'));
            }).then(() => setSendingNew(false));
          } else if (kind === 'receipt' || kind === 'payment') {
            setNotice('');
            void settlement.submit(() => postSettlement(submitOperation, {
              kind, partyId, pumpId, paymentAccountId, allocationId, allocationAmount, amount, date,
            }), posted);
          } else {
            save.mutate();
          }
        }}
      />
      {guard.dialog}
    </AppScreen>
  );
}

function allowedFor(kind: EntryKind, permissions: string[]): boolean {
  if (kind === 'receipt') return permissions.includes('ledger.party.manage') || permissions.includes('accounting.manage');
  if (kind === 'payment') return permissions.includes('ledger.pump.manage') || permissions.includes('accounting.manage');
  if (kind === 'loan') return permissions.includes('loans.manage');
  if (kind === 'cash-credit') return permissions.includes('cash_credit.manage');
  if (kind === 'capital') return permissions.includes('capital.manage');
  if (kind === 'fixed') return permissions.includes('expenses.enter') || permissions.includes('expenses.manage') || permissions.includes('accounting.manage');
  if (kind === 'fastag' || kind === 'recharge' || kind === 'toll' || kind === 'aggregate' || kind === 'refund') return permissions.includes('fastag.manage');
  if (kind === 'transfer') return permissions.includes('accounting.manage');
  if (kind === 'emi') return permissions.includes('loans.manage');
  if (kind === 'salary-pay') return permissions.includes('driver_compensation.manage');
  if (kind === 'drawdown' || kind === 'repay' || kind === 'interest') return permissions.includes('cash_credit.manage');
  return permissions.includes('driver_compensation.manage') || permissions.includes('driver_salary.read');
}
