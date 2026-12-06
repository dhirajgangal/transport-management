import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { showSuccess } from '@/components/Toast';
import { ErrorState } from '@/components/ErrorState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadRows } from '@/features/accounting/accountingApi';
import { canManageAccounting, canReadAccounting } from '@/features/accounting/contract';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { space } from '@/theme/tokens';

type Row = Record<string, unknown>;
type Draft = { id: number | null; name: string; account_type: string; gl_account_id: string; bank_name: string; masked_account_number: string };

const EMPTY: Draft = { id: null, name: '', account_type: 'bank', gl_account_id: '', bank_name: '', masked_account_number: '' };

/** Cash and bank accounts. Archiving stops new entries; the statement and its history stay. */
export function PaymentAccountsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && canReadAccounting(permissions);
  const manage = canManageAccounting(permissions);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [archiving, setArchiving] = useState<Row | null>(null);
  const accounts = useQuery({ queryKey: tenantKey({ userId, companyId }, 'payment-accounts'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/payment-accounts', 'payment_accounts', signal) });
  const chart = useQuery({ queryKey: tenantKey({ userId, companyId }, 'accounting-list', 'asset-accounts'), enabled: allowed && manage && draft?.id === null, retry: false, queryFn: ({ signal }) => loadRows('/accounting/accounts?classification=asset&active_only=1&per_page=100', 'accounts', signal) });
  // The server refuses a second account with the same name, so a resend cannot duplicate one.
  const save = useMutation({
    mutationFn: (request: { method: 'POST' | 'PATCH'; path: string; body: Row }) => api.request(request),
    onSuccess: async () => {
      showSuccess(t('common.saved'));
      setDraft(null);
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'payment-accounts') });
    },
  });
  const header = { title: t('accounts.paymentAccounts'), fallback: '/(app)/accounts' as const, icon: 'wallet' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const set = (key: keyof Draft) => (value: string) => setDraft((current) => (current ? { ...current, [key]: value } : current));
  const submit = () => {
    if (!draft) return;
    const details = { name: draft.name.trim(), bank_name: draft.bank_name.trim() || null, masked_account_number: draft.masked_account_number.trim() || null };
    save.mutate(draft.id === null
      ? { method: 'POST', path: '/accounting/payment-accounts', body: { ...details, account_type: draft.account_type, gl_account_id: Number(draft.gl_account_id) } }
      : { method: 'PATCH', path: `/accounting/payment-accounts/${draft.id}`, body: details });
  };
  const status = (row: Row, next: 'active' | 'archived') => save.mutate({ method: 'PATCH', path: `/accounting/payment-accounts/${String(row.id)}`, body: { status: next } });
  const failure = readClassified(save.error)?.message;
  return (
    <AppScreen art="payments" scroll header={header} footer={manage && !draft ? <AppButton label={t('rep.addAccount')} onPress={() => { save.reset(); setDraft(EMPTY); }} /> : undefined}>
      {failure ? <AppText accessibilityLiveRegion="polite">{failure}</AppText> : null}
      {draft ? (
        <AppCard style={{ gap: space.md }}>
          <AppInput required label={t('rep.accountName')} value={draft.name} onChangeText={set('name')} />
          {draft.id === null ? (
            <>
              <ChoiceChips group={t('rep.accountType')} value={draft.account_type} onChange={(account_type) => setDraft({ ...draft, account_type, gl_account_id: '' })} options={[{ id: 'bank', label: t('rep.code.bank') }, { id: 'cash', label: t('rep.code.cash') }]} />
              <SelectInput searchable label={t('rep.ledgerAccount')} value={draft.gl_account_id} onChange={set('gl_account_id')} options={(chart.data ?? []).filter((row) => (draft.account_type === 'cash' ? ['cash', 'petty_cash'] : ['bank']).includes(textOf(row, 'cash_kind'))).map((row) => ({ id: String(row.id), label: `${textOf(row, 'code')} · ${textOf(row, 'name')}` }))} />
              <AppText variant="caption" muted>{t('rep.fixedAfter')}</AppText>
            </>
          ) : null}
          <AppInput label={t('rep.bankName')} value={draft.bank_name} onChangeText={set('bank_name')} />
          <AppInput label={t('rep.masked')} value={draft.masked_account_number} onChangeText={set('masked_account_number')} />
          <AppButton label={t('ops.save')} loading={save.isPending} disabled={!draft.name.trim() || (draft.id === null && !draft.gl_account_id)} onPress={submit} />
          <AppButton label={t('common.cancel')} variant="secondary" onPress={() => setDraft(null)} />
        </AppCard>
      ) : null}
      {accounts.isLoading ? <SkeletonLoader rows={3} /> : null}
      {accounts.isError ? <ErrorState onRetry={() => { void accounts.refetch(); }} /> : null}
      {(accounts.data ?? []).map((row) => {
        const archived = textOf(row, 'status') === 'archived';
        return (
          <AppCard key={String(row.id)} style={{ gap: space.sm }}>
            <AppText weight="semibold">{textOf(row, 'name')}</AppText>
            <AppText variant="caption" muted>{[t(`rep.code.${textOf(row, 'account_type')}`), textOf(row, 'bank_name'), textOf(row, 'masked_account_number')].filter(Boolean).join(' · ')}</AppText>
            {archived ? <StatusBadge label={t('rep.archived')} tone="neutral" /> : null}
            <AppButton label={t('accounts.statement')} variant="secondary" onPress={() => router.push(`/(app)/accounts/statement/payment/${String(row.id)}` as '/(app)/accounts')} />
            {manage ? (
              <View style={{ flexDirection: 'row', gap: space.md }}>
                <View style={{ flex: 1 }}><AppButton label={t('rep.edit')} variant="secondary" onPress={() => { save.reset(); setDraft({ id: Number(row.id), name: textOf(row, 'name'), account_type: textOf(row, 'account_type'), gl_account_id: '', bank_name: textOf(row, 'bank_name'), masked_account_number: textOf(row, 'masked_account_number') }); }} /></View>
                <View style={{ flex: 1 }}><AppButton label={t(archived ? 'rep.restore' : 'rep.archive')} variant="secondary" onPress={() => (archived ? status(row, 'active') : setArchiving(row))} /></View>
              </View>
            ) : null}
          </AppCard>
        );
      })}
      <ConfirmationDialog
        visible={archiving !== null}
        title={t('rep.archive')}
        body={t('rep.archiveNote')}
        tone="danger"
        rows={[{ label: t('rep.accountName'), value: textOf(archiving ?? {}, 'name') }]}
        onCancel={() => setArchiving(null)}
        onConfirm={() => { if (archiving) status(archiving, 'archived'); setArchiving(null); }}
      />
    </AppScreen>
  );
}
