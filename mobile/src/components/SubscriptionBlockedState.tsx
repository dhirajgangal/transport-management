import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';

export function SubscriptionBlockedState() {
  const { t } = useTranslation();
  return (
    <View style={{ gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>
        {t('subscription.restrictedTitle')}
      </AppText>
      <AppText muted>{t('subscription.restrictedBody')}</AppText>
      <AppText>{t('subscription.pendingKept')}</AppText>
      <AppText>{t('subscription.livePayment')}</AppText>
      <AppText muted>{t('subscription.synthetic')}</AppText>
    </View>
  );
}
