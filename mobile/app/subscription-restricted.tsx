import { useCanGoBack, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';

export default function SubscriptionRestrictedRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const canGoBack = useCanGoBack();
  return (
    <AppScreen scroll footer={canGoBack ? <AppButton label={t('denied.back')} trailing="›" onPress={() => router.back()} /> : undefined}>
      <SubscriptionBlockedState />
    </AppScreen>
  );
}
