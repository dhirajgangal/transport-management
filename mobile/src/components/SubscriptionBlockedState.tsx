import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { InfoNote } from '@/components/InfoNote';
import { StateCard } from '@/components/StateCard';
import { layout } from '@/theme/tokens';

export function SubscriptionBlockedState() {
  const { t } = useTranslation();
  return (
    <View style={{ gap: layout.stackGap }}>
      <StateCard icon="lock" title={t('subscription.restrictedTitle')} body={t('subscription.restrictedBody')} />
      <InfoNote text={t('subscription.pendingKept')} />
      <InfoNote text={t('subscription.livePayment')} />
    </View>
  );
}
