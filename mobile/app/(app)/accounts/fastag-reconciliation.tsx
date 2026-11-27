import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission } from '@/features/accounting/contract';
import { mutationRefusedOffline, newIdempotencyKey } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export default function FastagReconciliationRoute() {
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  const [stagedId, setStagedId] = useState('');
  const [linkId, setLinkId] = useState('');
  const [notice, setNotice] = useState('');
  const canReconcile = permissions.includes('fastag.manage');
  return (
    <View style={{ flex: 1 }}>
      <RecordList
        title={t('accounts.reconciliation')}
        path="/accounting/fastag/reconciliation"
        collection="staged_transactions"
        allowed={hasPermission(permissions, 'fastag.read', 'fastag.manage')}
        subtitle={t('accounts.reconcileNote')}
      />
      {canReconcile ? (
        <View style={{ paddingHorizontal: 18, paddingBottom: 12 + insets.bottom, gap: 8, backgroundColor: colors.background }}>
          {notice ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
          <AppInput label={t('accounts.targetId')} value={stagedId} onChangeText={setStagedId} keyboardType="number-pad" />
          <AppButton label={t('accounts.suggest')} onPress={() => { void suggest(); }} />
          <AppText muted>{linkId ? `${t('accounts.targetId')} ${linkId}` : t('accounts.reconcileNote')}</AppText>
          <AppButton label={t('accounts.approveLink')} variant="secondary" disabled={linkId === ''} onPress={() => { void approve(); }} />
        </View>
      ) : null}
    </View>
  );

  async function suggest(): Promise<void> {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (stagedId.trim() === '') {
      setNotice(t('validation.required'));
      return;
    }
    try {
      const response = await api.request<{ reconciliation?: { id?: number } }>({
        method: 'POST',
        path: `/accounting/fastag/reconciliation/suggest-individual/${stagedId.trim()}`,
      });
      const id = response.data.reconciliation?.id;
      if (typeof id === 'number') setLinkId(String(id));
      setNotice('');
    } catch (error) {
      const classified = readClassified(error);
      if (classified && !shouldEndSession(classified)) setNotice(classified.message);
    }
  }

  async function approve(): Promise<void> {
    if (linkId === '') {
      setNotice(t('validation.required'));
      return;
    }
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    try {
      await api.request({
        method: 'POST',
        path: `/accounting/fastag/reconciliation/${linkId}/approve`,
        idempotencyKey: newIdempotencyKey(),
        body: { create_journal: false },
      });
      setNotice(t('accounts.accrued'));
    } catch (error) {
      const classified = readClassified(error);
      if (classified && !shouldEndSession(classified)) setNotice(classified.message);
    }
  }
}
