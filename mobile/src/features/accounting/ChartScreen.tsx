import { useState } from 'react';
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
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadRows } from '@/features/accounting/accountingApi';
import { canManageAccounting, canReadAccounting } from '@/features/accounting/contract';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { space } from '@/theme/tokens';

type Row = Record<string, unknown>;
const KINDS = ['cash', 'petty_cash', 'bank'] as const;

/** Chart of accounts. Only a company's own asset ledger can be added or marked as holding money. */
export function ChartScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && canReadAccounting(permissions);
  const manage = canManageAccounting(permissions);
  const [draft, setDraft] = useState<{ code: string; name: string; kind: string } | null>(null);
  const [marking, setMarking] = useState<{ row: Row; kind: string } | null>(null);
  const [choosing, setChoosing] = useState<number | null>(null);
  const accounts = useQuery({ queryKey: tenantKey({ userId, companyId }, 'accounting-list', 'chart'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/accounts?per_page=100', 'accounts', signal) });
  // The server refuses a repeated code and keeps a repeated classification, so a resend is safe.
  const save = useMutation({
    mutationFn: (request: { path: string; body: Row }) => api.request({ method: 'POST', ...request }),
    onSuccess: async () => {
      showSuccess(t('common.saved'));
      setDraft(null);
      setChoosing(null);
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
    },
  });
  const header = { title: t('accounts.chart'), fallback: '/(app)/accounts' as const, icon: 'chart-accounts' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const name = (row: Row) => (locale === 'en' ? '' : textOf(row, `name_${locale}`)) || textOf(row, 'name');
  const failure = readClassified(save.error)?.message;
  const kinds = KINDS.map((id) => ({ id, label: t(`cash.kind.${id}`) }));
  return (
    <AppScreen art="accounting" scroll header={header} footer={manage && !draft ? <AppButton label={t('cash.add')} onPress={() => { save.reset(); setDraft({ code: '', name: '', kind: 'bank' }); }} /> : undefined}>
      {failure ? <AppText accessibilityLiveRegion="polite">{failure}</AppText> : null}
      {draft ? (
        <AppCard style={{ gap: space.md }}>
          <ChoiceChips group={t('cash.kindLabel')} value={draft.kind} onChange={(kind) => setDraft({ ...draft, kind })} options={kinds} />
          <AppInput required label={t('cash.code')} autoCapitalize="characters" value={draft.code} onChangeText={(code) => setDraft({ ...draft, code })} />
          <AppInput required label={t('cash.name')} value={draft.name} onChangeText={(value) => setDraft({ ...draft, name: value })} />
          <AppButton
            label={t('ops.save')}
            loading={save.isPending}
            disabled={!draft.code.trim() || !draft.name.trim()}
            onPress={() => save.mutate({ path: '/accounting/accounts', body: { code: draft.code.trim(), name: draft.name.trim(), classification: 'asset', normal_balance: 'debit', cash_kind: draft.kind } })}
          />
          <AppButton label={t('common.cancel')} variant="secondary" onPress={() => setDraft(null)} />
        </AppCard>
      ) : null}
      {/* Waiting, refused, failed and empty are different answers; none of them may leave a blank page. */}
      {accounts.isPending ? <SkeletonLoader rows={4} /> : null}
      {accounts.isError && readClassified(accounts.error)?.kind === 'forbidden' ? <PermissionDeniedState onBack={() => router.back()} /> : null}
      {accounts.isError && readClassified(accounts.error)?.status !== 403 ? <ErrorState onRetry={() => { void accounts.refetch(); }} /> : null}
      {accounts.isSuccess && accounts.data.length === 0 && !draft ? <EmptyState icon="chart-accounts" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
      {(accounts.data ?? []).map((row) => {
        const kind = textOf(row, 'cash_kind');
        const markable = manage && !kind && row.classification === 'asset' && row.is_system === false && row.is_active === true && row.is_postable === true;
        return (
          <AppCard key={String(row.id)} style={{ gap: space.sm }}>
            <AppText weight="semibold">{`${textOf(row, 'code')} · ${name(row)}`}</AppText>
            <AppText variant="caption" muted>{t(`cash.class.${textOf(row, 'classification')}`)}</AppText>
            {kind ? <StatusBadge label={t(`cash.kind.${kind}`)} tone="neutral" /> : null}
            {markable && choosing !== row.id ? <AppButton label={t('cash.mark')} variant="secondary" onPress={() => { save.reset(); setChoosing(Number(row.id)); }} /> : null}
            {markable && choosing === row.id ? <ChoiceChips group={t('cash.kindLabel')} value="" onChange={(value) => setMarking({ row, kind: value })} options={kinds} /> : null}
          </AppCard>
        );
      })}
      <ConfirmationDialog
        visible={marking !== null}
        title={t('cash.mark')}
        body={t('cash.markNote')}
        rows={[
          { label: t('cash.name'), value: textOf(marking?.row ?? {}, 'name') },
          { label: t('cash.kindLabel'), value: marking ? t(`cash.kind.${marking.kind as 'cash'}`) : '' },
        ]}
        onCancel={() => setMarking(null)}
        onConfirm={() => { if (marking) save.mutate({ path: `/accounting/accounts/${String(marking.row.id)}/cash-kind`, body: { cash_kind: marking.kind } }); setMarking(null); }}
      />
    </AppScreen>
  );
}
