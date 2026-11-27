import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { allocationDecision, fixedExpensePostingOffered } from '@/features/accounting/contract';
import { accrueCompensation, compensationAccrualScope } from '@/features/accounting/guardedActions';
import { useMutationGuard } from '@/session/useMutationGuard';
import { loadRows } from '@/features/accounting/accountingApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { clientUuidOrOmit, mutationRefusedOffline, newIdempotencyKey, textOf } from '@/features/operations/contract';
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
  const insets = useSafeAreaInsets();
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
  const [confirming, setConfirming] = useState(false);
  const [key, setKey] = useState(newIdempotencyKey);
  const entries = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'compensation-entries', tripId),
    enabled: kind === 'compensation' && tripId.trim() !== '',
    queryFn: ({ signal }) => loadRows(`/trips/${tripId.trim()}/compensation-entries`, 'compensation_entries', signal),
    retry: false,
  });
  const save = useMutation({
    mutationFn: async () => {
      const uuid = clientUuidOrOmit(key);
      const body: Record<string, string> = {};
      if (uuid) body.client_uuid = uuid;
      if (kind === 'receipt' || kind === 'payment') {
        const decision = allocationDecision(allocationId, allocationAmount);
        if (decision.status === 'incomplete') {
          throw new Error('allocation_incomplete');
        }
        const payload: Record<string, unknown> = kind === 'receipt'
          ? { party_id: Number(partyId), payment_account_id: Number(paymentAccountId), receipt_date: date.trim(), amount: amount.trim(), ...(uuid ? { client_uuid: uuid } : {}) }
          : { fuel_pump_id: Number(pumpId), payment_account_id: Number(paymentAccountId), payment_date: date.trim(), amount: amount.trim(), ...(uuid ? { client_uuid: uuid } : {}) };
        if (decision.status === 'include') {
          payload.allocations = [kind === 'receipt'
            ? { receivable_id: Number(decision.id), amount: decision.amount }
            : { payable_id: Number(decision.id), amount: decision.amount }];
        }
        return api.request({
          method: 'POST',
          path: kind === 'receipt' ? '/accounting/party-receipts' : '/accounting/pump-payments',
          body: payload,
          idempotencyKey: key,
        });
      }
      if (kind === 'loan') {
        return api.request({ method: 'POST', path: '/accounting/vehicle-loans', body: { vehicle_id: Number(vehicleId), lender_name: lender.trim(), start_date: date.trim(), original_principal: amount.trim(), terms_complete: false } });
      }
      if (kind === 'cash-credit') {
        return api.request({ method: 'POST', path: '/accounting/cash-credit-facilities', body: { name: name.trim(), lender_name: lender.trim(), credit_limit: amount.trim() } });
      }
      if (kind === 'capital') {
        Object.assign(body, { partner_id: partnerId, transaction_type: capitalType, transaction_date: date.trim(), amount: amount.trim() });
        if (paymentAccountId) body.payment_account_id = paymentAccountId;
        return api.request({ method: 'POST', path: '/accounting/capital-transactions', body, idempotencyKey: key });
      }
      if (kind === 'fixed') {
        Object.assign(body, { vehicle_id: vehicleId, expense_code: name.trim(), expense_date: date.trim(), amount: amount.trim() });
        return api.request({ method: 'POST', path: '/accounting/vehicle-fixed-expenses/enter', body, idempotencyKey: key });
      }
      if (kind === 'fastag') {
        return api.request({ method: 'POST', path: '/accounting/fastag-accounts', body: { name: name.trim(), provider_name: 'Manual', ...(vehicleId ? { vehicle_id: Number(vehicleId) } : {}) } });
      }
      if (kind === 'recharge') {
        Object.assign(body, { amount: amount.trim(), transaction_date: date.trim(), payment_account_id: paymentAccountId });
        return api.request({ method: 'POST', path: `/accounting/fastag-accounts/${accountId}/recharges`, body, idempotencyKey: key });
      }
      if (kind === 'emi') {
        return api.request({
          method: 'POST',
          path: `/accounting/vehicle-loans/${targetId.trim()}/payments`,
          idempotencyKey: key,
          body: { amount: amount.trim(), payment_date: date.trim(), ...(paymentAccountId ? { payment_account_id: Number(paymentAccountId) } : {}), ...(uuid ? { client_uuid: uuid } : {}) },
        });
      }
      if (kind === 'salary-pay') {
        return api.request({
          method: 'POST',
          path: `/accounting/driver-compensation-entries/${targetId.trim()}/payments`,
          idempotencyKey: key,
          body: { payment_account_id: Number(paymentAccountId), payment_date: date.trim(), ...(amount.trim() ? { amount: amount.trim() } : {}), ...(uuid ? { client_uuid: uuid } : {}) },
        });
      }
      if (kind === 'drawdown' || kind === 'repay') {
        return api.request({
          method: 'POST',
          path: `/accounting/cash-credit-facilities/${targetId.trim()}/${kind === 'drawdown' ? 'drawdowns' : 'principal-repayments'}`,
          idempotencyKey: key,
          body: { amount: amount.trim(), transaction_date: date.trim(), payment_account_id: Number(paymentAccountId), ...(uuid ? { client_uuid: uuid } : {}) },
        });
      }
      if (kind === 'interest') {
        return api.request({
          method: 'POST',
          path: `/accounting/cash-credit-facilities/${targetId.trim()}/interest-charges`,
          idempotencyKey: key,
          body: {
            amount: amount.trim(),
            transaction_date: date.trim(),
            settlement_mode: paymentAccountId ? 'pay_cash' : 'charge_to_facility',
            ...(paymentAccountId ? { payment_account_id: Number(paymentAccountId) } : {}),
            ...(uuid ? { client_uuid: uuid } : {}),
          },
        });
      }
      if (kind === 'aggregate') {
        return api.request({
          method: 'POST',
          path: `/accounting/fastag-accounts/${targetId.trim()}/aggregate-tolls`,
          idempotencyKey: key,
          body: { granularity, funding_source: 'wallet', amount: amount.trim(), transaction_date: date.trim(), ...(tripId.trim() ? { trip_id: Number(tripId) } : {}), ...(uuid ? { client_uuid: uuid } : {}) },
        });
      }
      if (kind === 'refund') {
        return api.request({
          method: 'POST',
          path: `/accounting/fastag-accounts/${targetId.trim()}/refunds`,
          idempotencyKey: key,
          body: { amount: amount.trim(), transaction_date: date.trim(), refund_of: refundOf, ...(uuid ? { client_uuid: uuid } : {}) },
        });
      }
      if (kind === 'transfer') {
        return api.request({
          method: 'POST',
          path: '/accounting/payment-account-transfers',
          idempotencyKey: key,
          body: {
            from_payment_account_id: Number(paymentAccountId),
            to_payment_account_id: Number(toAccountId),
            transfer_date: date.trim(),
            amount: amount.trim(),
            ...(uuid ? { client_uuid: uuid } : {}),
          },
        });
      }
      if (kind !== 'toll') {
        throw new Error('unsupported_entry');
      }
      Object.assign(body, { amount: amount.trim(), transaction_date: date.trim() });
      if (tripId.trim()) body.trip_id = tripId.trim();
      return api.request({ method: 'POST', path: `/accounting/fastag-accounts/${targetId.trim()}/toll-transactions`, body, idempotencyKey: key });
    },
    onSuccess: async () => {
      setKey(newIdempotencyKey());
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
      router.back();
    },
  });
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const classified = readClassified(save.error);
  const paymentChoices = (payments.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }));
  return (
    <ScrollView keyboardShouldPersistTaps="handled" style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t(`accounts.form.${kind}`)}</AppText>
      {kind === 'fixed' && !fixedExpensePostingOffered() ? <AppText muted>{t('accounts.fixedNotPosted')}</AppText> : null}
      {kind === 'cash-credit' || kind === 'interest' ? <AppText muted>{t('accounts.interestBlocked')}</AppText> : null}
      {kind === 'emi' ? <AppText muted>{t('accounts.emiNote')}</AppText> : null}
      {kind === 'aggregate' ? <AppText muted>{t('accounts.aggregateNote')}</AppText> : null}
      {kind === 'refund' ? <AppText muted>{t('accounts.refundNote')}</AppText> : null}
      {kind === 'capital' ? <AppText muted>{t('accounts.distributionBlocked')}</AppText> : null}
      {classified && !shouldEndSession(classified) ? <AppText style={{ color: colors.error }}>{classified.message}</AppText> : null}
      {accrual.error || notice ? <AppText style={{ color: colors.error }}>{accrual.error ?? notice}</AppText> : null}
      {kind === 'receipt' ? <ChoiceChips value={partyId} onChange={setPartyId} options={(options.data?.parties ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'payment' ? <ChoiceChips value={pumpId} onChange={setPumpId} options={(options.data?.fuel_pumps ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'capital' ? <ChoiceChips value={partnerId} onChange={setPartnerId} options={(options.data?.partners ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {kind === 'capital' ? <ChoiceChips value={capitalType} onChange={setCapitalType} options={[{ id: 'contribution', label: t('accounts.contribution') }, { id: 'withdrawal', label: t('accounts.withdrawal') }]} /> : null}
      {(kind === 'loan' || kind === 'fixed' || kind === 'fastag') ? <ChoiceChips value={vehicleId} onChange={setVehicleId} options={(options.data?.vehicles ?? []).map((item) => ({ id: String(item.id), label: item.label }))} /> : null}
      {(['emi', 'salary-pay', 'drawdown', 'repay', 'interest', 'aggregate', 'refund', 'toll', 'recharge'] as EntryKind[]).includes(kind) ? <AppInput label={t('accounts.targetId')} value={targetId} onChangeText={setTargetId} keyboardType="number-pad" /> : null}
      {(kind === 'receipt' || kind === 'payment' || kind === 'recharge' || kind === 'capital' || kind === 'transfer' || kind === 'emi' || kind === 'salary-pay' || kind === 'drawdown' || kind === 'repay' || kind === 'interest') ? <ChoiceChips value={paymentAccountId} onChange={setPaymentAccountId} options={paymentChoices} /> : null}
      {kind === 'transfer' ? <ChoiceChips value={toAccountId} onChange={setToAccountId} options={paymentChoices} /> : null}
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
        <AppButton label={t('ops.save')} disabled={save.isPending} onPress={() => {
          if (mutationRefusedOffline(online)) {
            setNotice(t('ops.offline'));
            return;
          }
          if ((kind === 'receipt' || kind === 'payment') && allocationDecision(allocationId, allocationAmount).status === 'incomplete') {
            setNotice(t('accounts.allocationIncomplete'));
            return;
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
          save.mutate();
        }}
      />
    </ScrollView>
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
