import { RequiredCheck } from '@/components/FieldParts';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import type { KitIconName } from '@/components/KitIcon';
import { showSuccess } from '@/components/Toast';
import { AppScreen } from '@/components/AppScreen';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { DateField } from '@/components/DateField';
import { SelectInput, type SelectOption } from '@/components/SelectInput';
import { RecordPicker } from '@/features/accounting/RecordPicker';
import { AppInput } from '@/components/AppInput';
import { MoreSection } from '@/components/MoreSection';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { fixedExpensePostingOffered } from '@/features/accounting/contract';
import { rechargeInputProblem, sendNewRecharge, sendNewSettlement, sendNewTransfer, settlementInputProblem, transferInputProblem, type PendingKind, FLOWS } from '@/features/accounting/pendingTransfer';
import { SavedTransferPanel } from '@/features/accounting/SavedTransferPanel';
import { sendSubmission, useSavedSubmission } from '@/features/shared/savedSubmission';
import { SubmissionPanel } from '@/features/shared/SubmissionPanel';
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
import { formatBusinessDate, formatInr } from '@/utils/money';
import { valueLabel } from '@/features/shared/labels';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { layout, space } from '@/theme/tokens';

export type EntryKind = 'receipt' | 'payment' | 'loan' | 'cash-credit' | 'capital' | 'fixed' | 'fastag' | 'recharge' | 'toll' | 'compensation' | 'transfer' | 'salary-pay' | 'aggregate' | 'refund';

const SAVED: Partial<Record<EntryKind, PendingKind>> = { receipt: 'receipt', payment: 'payment', recharge: 'recharge', transfer: 'transfer' };

/** The record the entry is posted against, for the kinds that have one besides a wallet. */

const EMPTY = {
  partyId: '', pumpId: '', vehicleId: '', paymentAccountId: '', toAccountId: '', partnerId: '', name: '', lender: '', provider: '',
  amount: '', date: '', tripId: '', allocationId: '', allocationAmount: '', paymentMethod: '', reference: '', walletScope: '', openingBalance: '', maskedTag: '', emiAmount: '', interestRate: '', installments: '',
};

const ENTRY_ICONS: Record<EntryKind, KitIconName> = {
  receipt: 'collection', payment: 'payment', loan: 'loan', 'cash-credit': 'cash-credit', capital: 'capital', fixed: 'expense',
  fastag: 'toll', recharge: 'toll', toll: 'toll', compensation: 'driver', transfer: 'sync', 'salary-pay': 'payment',
  aggregate: 'toll', refund: 'toll',
};

export function EntryForm({ kind, accountId, presetParty = '' }: { kind: EntryKind; accountId?: string; presetParty?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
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
  const walletKind = kind === 'recharge' || kind === 'toll' || kind === 'aggregate' || kind === 'refund';
  const wallets = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'fastag-wallets'),
    enabled: allowed && walletKind,
    queryFn: ({ signal }) => loadRows('/accounting/fastag-accounts', 'fastag_accounts', signal),
    retry: false,
  });
  const [values, setValues] = useState(() => ({ ...EMPTY, partyId: presetParty }));
  const { partyId, pumpId, vehicleId, paymentAccountId, toAccountId, partnerId, name, lender, provider, amount, date, tripId, allocationId, allocationAmount, paymentMethod, reference, emiAmount, interestRate, installments, walletScope, openingBalance, maskedTag } = values;
  const set = (field: keyof typeof EMPTY) => (value: string) => setValues((current) => ({ ...current, [field]: value }));
  const [capitalType, setCapitalType] = useState('contribution');
  const [granularity, setGranularity] = useState('trip_aggregate');
  const [refundOf, setRefundOf] = useState('toll');
  const [targetId, setTargetId] = useState(accountId ?? '');
  // The words of each chosen record, for the confirmation.
  const [names, setNames] = useState<Record<string, string>>({});
  const named = (field: string, apply: (id: string) => void) => (id: string, text: string) => {
    apply(id);
    setNames((current) => ({ ...current, [field]: text }));
  };
  const [notice, setNotice] = useState('');
  const accrual = useMutationGuard(compensationAccrualScope, t('error.body'));
  const settlement = useMutationGuard('settlement-' + kind, t('error.body'));
  const [confirming, setConfirming] = useState(false);
  // Transfers, receipts, pump payments and recharges are saved on the device before they are sent.
  const settlementKind: PendingKind = SAVED[kind] ?? 'transfer';
  const saves = SAVED[kind] !== undefined;
  const recovery = useSavedTransfer(saves && allowed, settlementKind);
  // While a first send is in flight the form stays; afterwards an unconfirmed record replaces it.
  const [sendingNew, setSendingNew] = useState(false);
  const [info, setInfo] = useState('');
  // An unconfirmed entry is already saved on the device, so leaving that view loses nothing.
  const showingSaved = saves && !sendingNew && recovery.saved.state !== 'none';
  const guard = useUnsavedGuard(!showingSaved && (targetId !== (accountId ?? '') || Object.entries(values).some(([key, value]) => value !== (key === 'partyId' ? presetParty : ''))));
  const [submitOperation, startNewOperation] = useOperationRequest();
  const entries = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'compensation-entries', tripId),
    enabled: kind === 'compensation' && tripId !== '',
    queryFn: ({ signal }) => loadRows(`/trips/${tripId}/compensation-entries`, 'compensation_entries', signal),
    retry: false,
  });
  // These are saved on the device before they are sent, so an unanswered one survives a restart.
  const scope = `entry.${kind}`;
  const durable = ['loan', 'cash-credit', 'fastag', 'aggregate', 'toll', 'refund'].includes(kind);
  const unconfirmed = useSavedSubmission(scope);
  const create = (path: string, body: Record<string, unknown>) => (durable
    ? sendSubmission(scope, { path, body, title: t(`accounts.form.${kind}`), summary: [name.trim(), lender.trim(), amount.trim() ? formatInr(amount.trim()) : '', date].filter(Boolean).join(' · ') })
    : submitOperation({ method: 'POST', path, body }));
  const save = useMutation({
    mutationFn: async () => {
      const dated = { amount: amount.trim(), transaction_date: date };
      const funded = { payment_account_id: Number(paymentAccountId) };
      switch (kind) {
        case 'loan':
          return create('/accounting/vehicle-loans', { vehicle_id: Number(vehicleId), lender_name: lender.trim(), start_date: date, original_principal: amount.trim(), terms_complete: false,
            ...(reference.trim() ? { loan_reference: reference.trim() } : {}), ...(emiAmount.trim() ? { emi_amount: emiAmount.trim() } : {}),
            ...(interestRate.trim() ? { interest_rate_percent: interestRate.trim() } : {}), ...(installments.trim() ? { total_installments: Number(installments.trim()) } : {}) });
        case 'cash-credit':
          return create('/accounting/cash-credit-facilities', { name: name.trim(), lender_name: lender.trim(), credit_limit: amount.trim() });
        case 'fastag':
          return create('/accounting/fastag-accounts', { name: name.trim(), ...(provider.trim() ? { provider_name: provider.trim() } : {}), ...(vehicleId ? { vehicle_id: Number(vehicleId) } : {}),
            ...(walletScope ? { wallet_scope: walletScope } : {}), ...(maskedTag.trim() ? { masked_tag_id: maskedTag.trim() } : {}),
            ...(openingBalance.trim() ? { opening_balance: openingBalance.trim(), opening_balance_known: true } : {}) });
        case 'capital':
          return create('/accounting/capital-transactions', { partner_id: partnerId, transaction_type: capitalType, ...dated, ...(vehicleId ? { vehicle_id: Number(vehicleId) } : {}), ...(paymentAccountId ? { payment_account_id: paymentAccountId } : {}) });
        case 'fixed':
          return create('/accounting/vehicle-fixed-expenses/enter', { vehicle_id: vehicleId, expense_code: name.trim(), expense_date: date, amount: amount.trim() });
        case 'salary-pay':
          return create(`/accounting/driver-compensation-entries/${targetId}/payments`, { ...funded, payment_date: date, ...(amount.trim() ? { amount: amount.trim() } : {}) });
        case 'aggregate':
          return create(`/accounting/fastag-accounts/${targetId}/aggregate-tolls`, { granularity, funding_source: 'wallet', ...dated,
            ...(granularity === 'daily_aggregate' ? { vehicle_id: Number(vehicleId) } : tripId ? { trip_id: Number(tripId) } : {}) });
        case 'refund':
          return create(`/accounting/fastag-accounts/${targetId}/refunds`, { ...dated, refund_of: refundOf, ...(refundOf === 'recharge' ? { payment_account_id: Number(paymentAccountId) } : {}) });
        case 'toll':
          return create(`/accounting/fastag-accounts/${targetId}/toll-transactions`, { ...dated, ...(tripId ? { trip_id: tripId } : {}) });
        default:
          throw new Error('unsupported_entry');
      }
    },
    onSuccess: async () => {
      startNewOperation();
      refreshAccounting();
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  const header = {
    title: t(`accounts.form.${kind}`), subtitle: kind === 'compensation' ? undefined : t('accounts.formSubtitle'),
    fallback: '/(app)/accounts' as const, icon: ENTRY_ICONS[kind],
  };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const choices = (rows: { id: number; label: string }[] | undefined): SelectOption[] => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const rowChoices = (rows: Record<string, unknown>[] | undefined): SelectOption[] => (rows ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }));
  const paymentChoices = rowChoices(payments.data);
  const walletChoices = rowChoices(wallets.data);
  const partyChoices = choices(options.data?.parties);
  const pumpChoices = choices(options.data?.fuel_pumps);
  const partnerChoices = choices(options.data?.partners);
  const vehicleChoices = choices(options.data?.vehicles);
  const nameIn = (list: SelectOption[], id: string) => list.find((choice) => choice.id === id)?.label ?? '';
  const refreshAccounting = () => {
    for (const name of ['accounting-list', 'statement', 'ledger', 'ledger-doc', 'accounting-receivables', 'accounting-payables']) {
      void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  const posted = () => {
    refreshAccounting();
    showSuccess(t('common.saved'));
    guard.leave(() => router.back());
  };
  // A resolved entry starts the form empty, so it cannot be saved again with one tap.
  const clearSaved = () => {
    setValues({ ...EMPTY, partyId: presetParty });
    setTargetId(accountId ?? '');
    setNames({});
  };
  const savedPosted = () => {
    clearSaved();
    posted();
  };
  if (durable && unconfirmed) {
    return (
      <AppScreen scroll header={header}>
        <SubmissionPanel scope={scope} record={unconfirmed} onDone={async () => { refreshAccounting(); }} />
      </AppScreen>
    );
  }
  if (showingSaved) {
    const subjects = kind === 'receipt' ? options.data?.parties : kind === 'payment' ? options.data?.fuel_pumps : undefined;
    return (
      <AppScreen scroll header={header}>
        {settlement.error || notice ? <AppText style={{ color: colors.error }}>{settlement.error ?? notice}</AppText> : null}
        {info ? <AppText>{info}</AppText> : null}
        <SavedTransferPanel
          kind={settlementKind}
          subjectName={(id) => (kind === 'recharge' ? nameIn(walletChoices, String(id)) : subjects?.find((item) => item.id === id)?.label ?? '') || `#${id}`}
          saved={recovery.saved}
          guard={settlement}
          accountName={(id) => nameIn(paymentChoices, String(id)) || `#${id}`}
          refusedOffline={() => {
            const refused = mutationRefusedOffline(online);
            setNotice(refused ? t('ops.offline') : '');
            return refused;
          }}
          onRetry={recovery.retry}
          onInfo={setInfo}
          onSent={savedPosted}
          onResolved={() => {
            clearSaved();
            refreshAccounting();
          }}
        />
      </AppScreen>
    );
  }
  const hasAmount = kind !== 'fastag' && kind !== 'compensation';
  const usesAccount = (kind === 'refund' && refundOf === 'recharge') || kind === 'receipt' || kind === 'payment' || kind === 'recharge' || kind === 'capital'
    || kind === 'salary-pay';
  const amountLabel = t(kind === 'loan' ? 'accounts.principal' : kind === 'cash-credit' ? 'accounts.creditLimit' : 'ops.amount');
  const dateLabel = t(kind === 'loan' ? 'accounts.startDate' : 'ops.entryDate');
  const summary = (): { label: string; value: string }[] => [
    { label: t('accounts.party'), value: kind === 'receipt' ? nameIn(partyChoices, partyId) : '' },
    { label: t('accounts.pumpName'), value: kind === 'payment' ? nameIn(pumpChoices, pumpId) : '' },
    { label: t('accounts.partner'), value: kind === 'capital' ? nameIn(partnerChoices, partnerId) : '' },
    { label: t('accounts.entryType'), value: kind === 'capital' ? t(capitalType === 'withdrawal' ? 'accounts.withdrawal' : 'accounts.contribution') : '' },
    { label: t('accounts.wallet'), value: walletKind ? nameIn(walletChoices, targetId) : '' },
    { label: t('accounts.vehicle'), value: nameIn(vehicleChoices, vehicleId) },
    { label: t('accounts.name'), value: name.trim() },
    { label: t('accounts.lender'), value: lender.trim() },
    { label: t('loan.reference'), value: kind === 'loan' ? reference.trim() : '' },
    { label: t('loan.emi'), value: kind === 'loan' && emiAmount.trim() ? formatInr(emiAmount.trim()) : '' },
    { label: t('loan.rate'), value: kind === 'loan' ? interestRate.trim() : '' },
    { label: t('loan.installments'), value: kind === 'loan' ? installments.trim() : '' },
    { label: t('accounts.provider'), value: provider.trim() },
    { label: t('fastag.scope'), value: kind === 'fastag' && walletScope ? t(walletScope === 'shared' ? 'fastag.shared' : 'fastag.individual') : '' },
    { label: t('fastag.maskedTag'), value: kind === 'fastag' ? maskedTag.trim() : '' },
    { label: t('fastag.openingBalance'), value: kind === 'fastag' && openingBalance.trim() ? formatInr(openingBalance.trim()) : '' },
    { label: t('accounts.entryType'), value: kind === 'refund' ? t(`accounts.form.${refundOf === 'recharge' ? 'recharge' : 'toll'}`) : '' },
    { label: t('accounts.pick.trip'), value: tripId ? names.trip ?? '' : '' },
    { label: t('accounts.pick.compensation'), value: kind === 'salary-pay' ? names.target ?? '' : '' },
    { label: t(kind === 'payment' ? 'accounts.pick.payable' : 'accounts.pick.receivable'), value: allocationId ? names.allocation ?? '' : '' },
    { label: t('accounts.allocationAmount'), value: allocationAmount.trim() ? formatInr(allocationAmount.trim()) : '' },
    { label: t('accounts.transferFrom'), value: kind === 'transfer' ? nameIn(paymentChoices, paymentAccountId) : '' },
    { label: t('accounts.transferTo'), value: kind === 'transfer' ? nameIn(paymentChoices, toAccountId) : '' },
    { label: t('accounts.paymentAccount'), value: usesAccount ? nameIn(paymentChoices, paymentAccountId) : '' },
    { label: t('accounts.fundedFrom'), value: kind === 'aggregate' ? t('accounts.wallet') : '' },
    { label: t('ops.paymentMode'), value: paymentMethod ? valueLabel(t, paymentMethod) : '' },
    { label: t('accounts.reference'), value: kind === 'loan' ? '' : reference.trim() },
    { label: amountLabel, value: hasAmount && amount.trim() ? formatInr(amount.trim()) : '' },
    { label: dateLabel, value: date ? formatBusinessDate(date, locale) : '' },
  ].filter((row) => row.value !== '');
  /** What stops this entry from being confirmed, or null. The server still validates every field. */
  const problem = () => {
    if (kind === 'receipt' || kind === 'payment') {
      return settlementInputProblem({ kind, partyId, pumpId, paymentAccountId, allocationId, allocationAmount, amount, date });
    }
    if (kind === 'transfer') return transferInputProblem({ fromAccountId: paymentAccountId, toAccountId, amount, date });
    if (kind === 'recharge') return rechargeInputProblem({ walletId: targetId, paymentAccountId, amount, date });
    // The same fields the server requires, so an incomplete entry never reaches the confirmation.
    const dated = [amount, date];
    const needed: Partial<Record<EntryKind, string[]>> = {
      loan: [vehicleId, lender, ...dated],
      'cash-credit': [name, lender, amount],
      fixed: [vehicleId, name, ...dated],
      capital: [partnerId, ...dated],
      fastag: [name],
      toll: [targetId, ...dated],
      refund: [targetId, ...dated],
      aggregate: [targetId, ...dated, ...(granularity === 'daily_aggregate' ? [vehicleId] : [])],
      'salary-pay': [targetId, paymentAccountId, ...dated],
    };
    if (needed[kind]?.some((value) => !value.trim())) {
      return 'validation.required' as const;
    }
    return null;
  };
  const confirmSaved = () => {
    setNotice('');
    setSendingNew(true);
    void settlement.submit(
      () => (kind === 'transfer'
        ? sendNewTransfer({ fromAccountId: paymentAccountId, toAccountId, amount, date })
        : kind === 'recharge'
          ? sendNewRecharge({ walletId: targetId, paymentAccountId, amount, date })
          : sendNewSettlement({ kind: kind as 'receipt' | 'payment', partyId, pumpId, paymentAccountId, allocationId, allocationAmount, amount, date, paymentMethod, reference })),
      (outcome) => {
        if (outcome === 'posted') {
          savedPosted();
          return;
        }
        clearSaved();
        refreshAccounting();
        setInfo(t(`${FLOWS[settlementKind].text}Cancelled`));
      },
    ).then(() => setSendingNew(false));
  };
  const message = (classified && !shouldEndSession(classified) ? classified.message : '') || settlement.error || accrual.error || notice;
  const busy = save.isPending || settlement.submitting;
  const note = kind === 'fixed' && !fixedExpensePostingOffered() ? 'accounts.fixedNotPosted' as const
    : kind === 'cash-credit' ? 'accounts.interestBlocked' as const
      : kind === 'loan' ? 'accounts.loanNote' as const
        : kind === 'aggregate' ? 'accounts.aggregateNote' as const
          : kind === 'refund' ? 'accounts.refundNote' as const
            : kind === 'capital' ? 'accounts.distributionBlocked' as const : null;
  const select = (label: string, value: string, list: SelectOption[], onChange: (id: string) => void, required = true) => (
    <SelectInput required={required} label={label} value={value} options={list} onChange={onChange} />
  );
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      scroll
      header={header}
      footer={kind === 'compensation' ? undefined : (
        <>
          {message ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{message}</AppText> : null}
          <AppButton label={t('ops.save')} trailing="›" loading={busy} disabled={busy} onPress={() => {
            if (mutationRefusedOffline(online)) {
              setNotice(t('ops.offline'));
              return;
            }
            const stop = problem();
            setNotice(stop ? t(stop) : '');
            setInfo('');
            if (!stop) setConfirming(true);
          }} />
        </>
      )}
    >
      {note ? <AppText muted>{t(note)}</AppText> : null}
      {info ? <AppText>{info}</AppText> : null}
      <AppCard style={{ gap: layout.stackGap }}>
        {kind === 'receipt' ? select(t('accounts.party'), partyId, partyChoices, (id) => setValues((current) => ({ ...current, partyId: id, allocationId: '' }))) : null}
        {kind === 'payment' ? select(t('accounts.pumpName'), pumpId, pumpChoices, (id) => setValues((current) => ({ ...current, pumpId: id, allocationId: '' }))) : null}
        {kind === 'capital' ? select(t('accounts.partner'), partnerId, partnerChoices, set('partnerId')) : null}
        {kind === 'capital' ? <ChoiceChips value={capitalType} onChange={setCapitalType} options={[{ id: 'contribution', label: t('accounts.contribution') }, { id: 'withdrawal', label: t('accounts.withdrawal') }]} /> : null}
        {walletKind ? select(t('accounts.wallet'), targetId, walletChoices, setTargetId) : null}
        {kind === 'loan' || kind === 'fixed' || kind === 'fastag' || kind === 'capital' ? select(t('accounts.vehicle'), vehicleId, vehicleChoices, set('vehicleId'), kind === 'loan' || kind === 'fixed') : null}
        {kind === 'salary-pay' || kind === 'compensation' || kind === 'toll' || kind === 'aggregate' ? (
          <RecordPicker source="trip" label={t('accounts.pick.trip')} value={tripId} onChange={named('trip', (id) => {
            set('tripId')(id);
            if (kind === 'salary-pay') setTargetId('');
          })} />
        ) : null}
        {kind === 'salary-pay' ? <RecordPicker source="compensation" parentId={tripId} label={t('accounts.pick.compensation')} value={targetId} onChange={named('target', setTargetId)} /> : null}
        {kind === 'cash-credit' || kind === 'fastag' || kind === 'fixed' ? <AppInput required label={t('accounts.name')} value={name} onChangeText={set('name')} /> : null}
        {kind === 'fastag' ? <AppInput label={t('accounts.provider')} helper={t('accounts.providerHint')} value={provider} onChangeText={set('provider')} /> : null}
        {kind === 'fastag' ? (
          <MoreSection label={t('entry.moreDetails')} summary={[maskedTag, openingBalance].filter(Boolean).join(' · ')}>
            <SelectInput label={t('fastag.scope')} value={walletScope} onChange={set('walletScope')} options={[{ id: 'individual', label: t('fastag.individual') }, { id: 'shared', label: t('fastag.shared') }]} />
            <AppInput label={t('fastag.maskedTag')} value={maskedTag} onChangeText={set('maskedTag')} />
            <AppInput label={t('fastag.openingBalance')} value={openingBalance} onChangeText={set('openingBalance')} keyboardType="decimal-pad" />
          </MoreSection>
        ) : null}
        {kind === 'loan' || kind === 'cash-credit' ? <AppInput required label={t('accounts.lender')} value={lender} onChangeText={set('lender')} /> : null}
        {kind === 'loan' ? (
          <MoreSection label={t('loan.terms')} summary={[reference, emiAmount, interestRate, installments].filter(Boolean).join(' · ')}>
            <AppInput label={t('loan.reference')} value={reference} onChangeText={set('reference')} />
            <AppInput label={t('loan.emi')} value={emiAmount} onChangeText={set('emiAmount')} keyboardType="decimal-pad" />
            <AppInput label={t('loan.rate')} value={interestRate} onChangeText={set('interestRate')} keyboardType="decimal-pad" />
            <AppInput label={t('loan.installments')} value={installments} onChangeText={set('installments')} keyboardType="number-pad" />
          </MoreSection>
        ) : null}
        {kind === 'transfer' ? (
          <>
            {select(t('accounts.transferFrom'), paymentAccountId, paymentChoices, set('paymentAccountId'))}
            {select(t('accounts.transferTo'), toAccountId, paymentChoices, set('toAccountId'))}
          </>
        ) : null}
        {hasAmount ? <AppInput required label={amountLabel} value={amount} onChangeText={set('amount')} keyboardType="decimal-pad" /> : null}
        {hasAmount && kind !== 'cash-credit' ? <DateField required label={dateLabel} value={date} onChange={set('date')} /> : null}
        {kind === 'receipt' || kind === 'payment' ? (
          <View style={{ gap: layout.labelGap }}>
            <AppText variant="label">{`${t('ops.paymentMode')} (${t('accounts.optional')})`}</AppText>
            <ChoiceChips value={paymentMethod} onChange={(id) => set('paymentMethod')(id === paymentMethod ? '' : id)} options={['cash', 'online', 'other'].map((id) => ({ id, label: valueLabel(t, id) }))} />
          </View>
        ) : null}
        {usesAccount ? select(t('accounts.paymentAccount'), paymentAccountId, paymentChoices, set('paymentAccountId')) : null}
        {kind === 'aggregate' ? <AppText muted>{`${t('accounts.fundedFrom')}: ${t('accounts.wallet')}`}</AppText> : null}
        {kind === 'aggregate' ? <ChoiceChips value={granularity} onChange={setGranularity} options={[{ id: 'trip_aggregate', label: t('accounts.tripAggregate') }, { id: 'daily_aggregate', label: t('accounts.dailyAggregate') }]} /> : null}
        {kind === 'aggregate' && granularity === 'daily_aggregate' ? select(t('accounts.vehicle'), vehicleId, vehicleChoices, set('vehicleId')) : null}
        {kind === 'refund' ? <ChoiceChips value={refundOf} onChange={setRefundOf} options={[{ id: 'toll', label: t('accounts.form.toll') }, { id: 'recharge', label: t('accounts.form.recharge') }]} /> : null}
        {kind === 'receipt' || kind === 'payment' ? <AppInput label={`${t('accounts.reference')} (${t('accounts.optional')})`} value={reference} onChangeText={set('reference')} maxLength={128} /> : null}
      </AppCard>
      {kind === 'receipt' || kind === 'payment' ? (
        <AppCard style={{ gap: layout.stackGap }}>
          <RecordPicker
            source={kind === 'receipt' ? 'receivable' : 'payable'}
            parentId={kind === 'receipt' ? partyId : pumpId}
            label={`${t(kind === 'receipt' ? 'accounts.pick.receivable' : 'accounts.pick.payable')} (${t('accounts.optional')})`}
            value={allocationId}
            onChange={named('allocation', set('allocationId'))}
          />
          <AppInput required={Boolean(allocationId)} label={t('accounts.allocationAmount')} value={allocationAmount} onChangeText={set('allocationAmount')} keyboardType="decimal-pad" />
        </AppCard>
      ) : null}
      {kind === 'compensation' ? (
        <View style={{ gap: space.sm }}>
          {message ? <AppText style={{ color: colors.error }}>{message}</AppText> : null}
          {(entries.data ?? []).map((row) => (
            <AppCard key={String(row.id)} style={{ gap: space.xs }}>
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
            </AppCard>
          ))}
        </View>
      ) : null}
      <ConfirmationDialog
        visible={confirming}
        title={t('accounts.confirmTitle')}
        rows={summary()}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          if (saves) confirmSaved();
          else save.mutate();
        }}
      />
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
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
  if (kind === 'salary-pay') return permissions.includes('driver_compensation.manage');
  return permissions.includes('driver_compensation.manage') || permissions.includes('driver_salary.read');
}
