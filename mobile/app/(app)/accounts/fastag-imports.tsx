import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission, liveProviderEnabled } from '@/features/accounting/contract';
import { mutationRefusedOffline } from '@/features/operations/contract';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export default function FastagImportsRoute() {
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  const [notice, setNotice] = useState('');
  return (
    <View style={{ flex: 1 }}>
      <RecordList
        title={t('accounts.imports')}
        path="/accounting/fastag/statement-imports"
        collection="statement_imports"
        allowed={hasPermission(permissions, 'fastag.import')}
        subtitle={liveProviderEnabled() ? '' : t('accounts.importNote')}
      />
      {permissions.includes('fastag.import') ? (
        <View style={{ paddingHorizontal: 18, paddingBottom: 12 + insets.bottom, backgroundColor: colors.background }}>
          {notice ? <AppText style={{ color: colors.error, marginBottom: 8 }}>{notice}</AppText> : null}
          <AppButton label={t('accounts.imports')} onPress={() => { void upload(); }} />
        </View>
      ) : null}
    </View>
  );

  async function upload(): Promise<void> {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    const picker = await import('expo-document-picker');
    const result = await picker.getDocumentAsync({
      copyToCacheDirectory: true,
      multiple: false,
      type: ['text/csv', 'text/comma-separated-values', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'],
    });
    if (result.canceled || result.assets.length === 0 || !result.assets[0]) {
      return;
    }
    const asset = result.assets[0];
    const form = new FormData();
    form.append('file', { uri: asset.uri, name: asset.name, type: asset.mimeType ?? 'text/csv' } as unknown as Blob);
    try {
      await api.request({ method: 'POST', path: '/accounting/fastag/statement-imports', formData: form });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
      setNotice('');
    } catch {
      setNotice(t('error.body'));
    }
  }
}
