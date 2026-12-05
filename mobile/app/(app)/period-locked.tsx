import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { StateCard } from '@/components/StateCard';

/** Shown when the server refuses a write into a closed accounting month. The entry stays underneath. */
export default function PeriodLockedRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const back = () => (router.canGoBack() ? router.back() : router.replace('/(app)/home'));
  return (
    <AppScreen
      header={{ title: t('periodLocked.title'), fallback: '/(app)/home', icon: 'reports' }}
      footer={<AppButton label={t('periodLocked.back')} trailing="›" onPress={back} />}
    >
      <StateCard icon="document" title={t('periodLocked.title')} body={t('periodLocked.body')} />
    </AppScreen>
  );
}
