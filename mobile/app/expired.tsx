import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { StateCard } from '@/components/StateCard';

export default function ExpiredRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  return (
    <AppScreen scroll footer={<AppButton label={t('session.signInAgain')} trailing="›" onPress={() => router.replace('/login')} />}>
      <StateCard icon="lock" title={t('session.expiredTitle')} body={t('session.expiredBody')} />
    </AppScreen>
  );
}
