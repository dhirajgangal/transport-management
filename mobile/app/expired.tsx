import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';

export default function ExpiredRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  return (
    <AppScreen>
      <AppText weight="bold" style={{ fontSize: 28 }}>
        {t('session.expiredTitle')}
      </AppText>
      <AppText muted>{t('session.expiredBody')}</AppText>
      <AppButton label={t('session.signInAgain')} onPress={() => router.replace('/login')} />
    </AppScreen>
  );
}
