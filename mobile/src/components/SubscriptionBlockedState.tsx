import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { InfoNote } from '@/components/InfoNote';
import { StateCard } from '@/components/StateCard';
import { useSessionStore } from '@/stores/sessionStore';
import { layout } from '@/theme/tokens';

/** `code` is the server's refusal, so a full plan is not described as a missing feature. */
export function SubscriptionBlockedState({ code }: { code?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const role = useSessionStore((state) => state.active?.role);
  return (
    <View style={{ gap: layout.stackGap }}>
      <StateCard
        icon="lock"
        scene="subscription"
        title={t(code === 'subscription_quota_exceeded' ? 'saas.limitTitle' : code && code !== 'subscription_feature_denied' ? 'saas.expiredTitle' : 'subscription.restrictedTitle')}
        body={t(role === 'driver' ? 'saas.askOwner' : code === 'subscription_quota_exceeded' ? 'saas.limitReached' : code && code !== 'subscription_feature_denied' ? 'saas.expiredBody' : 'subscription.restrictedBody')}
      />
      {role === 'owner' || role === 'office_staff' ? (
        <>
          <AppButton label={t('saas.viewPlan')} onPress={() => router.push('/subscription')} />
          <AppButton label={t('saas.support')} variant="secondary" onPress={() => router.push('/(app)/support')} />
        </>
      ) : null}
      <InfoNote text={t('subscription.pendingKept')} />
      {code && code !== 'subscription_feature_denied' ? <InfoNote text={t('subscription.livePayment')} /> : null}
    </View>
  );
}
