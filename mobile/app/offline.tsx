import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { InfoNote } from '@/components/InfoNote';
import { StateCard } from '@/components/StateCard';
import { syncEngineStatus } from '@/sync/syncService';
import { useSessionStore } from '@/stores/sessionStore';

export default function OfflineRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const restore = useSessionStore((state) => state.restore);
  return (
    <AppScreen
      scroll
      header={{ title: t('offline.title'), subtitle: t('offline.subtitle'), icon: 'offline' }}
      footer={
        <AppButton
          label={t('common.retry')}
          trailing="›"
          onPress={() => {
            void restore().then(() => router.replace('/'));
          }}
        />
      }
    >
      <StateCard
        icon="offline"
        title={t('offline.syncTitle')}
        body={syncEngineStatus().persistence === 'encrypted' ? t('offline.syncBody') : t('offline.encryptionBlocked')}
      />
      <InfoNote text={t('subscription.pendingKept')} />
    </AppScreen>
  );
}
