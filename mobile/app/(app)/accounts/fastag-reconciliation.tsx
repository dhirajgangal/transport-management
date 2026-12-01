import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { approveFastagLink, fastagReconciliationScope, suggestFastagLink } from '@/features/accounting/guardedActions';
import { useMutationGuard } from '@/session/useMutationGuard';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission } from '@/features/accounting/contract';
import { mutationRefusedOffline } from '@/features/operations/contract';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export default function FastagReconciliationRoute() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  const [stagedId, setStagedId] = useState('');
  const [link, setLink] = useState<{ id: string; generation: number }>();
  const [notice, setNotice] = useState('');
  const guard = useMutationGuard(fastagReconciliationScope, t('error.body'));
  const linkId = link?.generation === guard.generation ? link.id : '';
  const canReconcile = permissions.includes('fastag.manage');
  return (
    <RecordList
        title={t('accounts.reconciliation')}
        path="/accounting/fastag/reconciliation"
        collection="staged_transactions"
        allowed={hasPermission(permissions, 'fastag.read', 'fastag.manage')}
        subtitle={t('accounts.reconcileNote')}
      footer={canReconcile ? (
        <>
          {guard.error || notice ? <AppText style={{ color: colors.error }}>{guard.error ?? notice}</AppText> : null}
          <AppInput label={t('accounts.targetId')} value={stagedId} onChangeText={(value) => { setStagedId(value); setLink(undefined); }} editable={!guard.submitting} keyboardType="number-pad" />
          <AppButton disabled={guard.submitting} accessibilityState={{ busy: guard.submitting }} label={t(guard.submitting ? 'common.loading' : 'accounts.suggest')} onPress={() => { void suggest(); }} />
          <AppText muted>{linkId ? `${t('accounts.targetId')} ${linkId}` : t('accounts.reconcileNote')}</AppText>
          <AppButton label={t('accounts.approveLink')} variant="secondary" disabled={linkId === '' || guard.submitting} accessibilityState={{ busy: guard.submitting }} onPress={() => { void approve(); }} />
        </>
      ) : undefined}
    />
  );

  async function suggest(): Promise<void> {
    if (!canReconcile) return;
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (stagedId.trim() === '') {
      setNotice(t('validation.required'));
      return;
    }
    await guard.submit(() => {
      setNotice('');
      return suggestFastagLink(stagedId.trim());
    }, (id) => setLink(typeof id === 'number' ? { id: String(id), generation: guard.generation } : undefined));
  }

  async function approve(): Promise<void> {
    if (linkId === '' || !canReconcile) return;
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    await guard.submit(() => {
      setNotice('');
      return approveFastagLink(linkId);
    }, () => {
      setLink(undefined);
      setNotice(t('accounts.reconciliationApproved'));
    });
  }
}
