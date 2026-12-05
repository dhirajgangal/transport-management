import { router } from 'expo-router';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { StateCard } from '@/components/StateCard';
import { layout } from '@/theme/tokens';

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useTranslation();
  const online = useConnectivityStore((state) => state.online);
  return (
    <View style={{ gap: layout.stackGap }}>
      <StateCard icon="offline" tone="error" title={t('error.title')} body={t('error.body')} />
      {/* Without a connection a list cannot load, but entries can still be recorded. */}
      {!online ? <AppButton label={t('offline.title')} variant="secondary" onPress={() => router.push('/(app)/sync')} /> : null}
      {onRetry ? <AppButton label={t('common.retry')} trailing="›" onPress={onRetry} /> : null}
    </View>
  );
}
