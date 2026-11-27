import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { OfflineBanner } from '@/components/OfflineBanner';
import { syncEngineStatus } from '@/sync/syncService';
import { useSessionStore } from '@/stores/sessionStore';

export default function OfflineRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const restore = useSessionStore((state) => state.restore);
  return (
    <AppScreen scroll>
      <OfflineBanner />
      <AppHeader title={t('offline.title')} subtitle={t('offline.subtitle')} />
      <AppText weight="bold">{t('offline.syncTitle')}</AppText>
      <AppText>{syncEngineStatus().persistence === 'encrypted' ? t('offline.syncBody') : t('offline.encryptionBlocked')}</AppText>
      <AppText>{t('subscription.pendingKept')}</AppText>
      <AppButton
        label={t('common.retry')}
        onPress={() => {
          void restore().then(() => router.replace('/'));
        }}
      />
    </AppScreen>
  );
}
