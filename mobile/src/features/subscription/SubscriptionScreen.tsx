import { useQuery } from '@tanstack/react-query';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { getSubscriptionCurrent } from '@/api/auth';
import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatBusinessDate, formatInr } from '@/utils/money';

export function SubscriptionScreen() {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const canRead = authenticated && (role === 'owner' || permissions.includes('subscription.read'));
  const query = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'subscription-current'),
    enabled: canRead,
    queryFn: async () => (await getSubscriptionCurrent(api)).data,
    retry: false,
  });

  return (
    <AppScreen scroll>
      <AppHeader title={t('subscription.title')} subtitle={t('subscription.subtitle')} />
      {!canRead ? <AppText>{t('subscription.driverBlocked')}</AppText> : null}
      {canRead && query.isLoading ? <LoadingState /> : null}
      {canRead && query.isError ? <SubscriptionError error={query.error} onRetry={() => void query.refetch()} /> : null}
      {canRead && query.data ? (
        <AppCard style={{ gap: 8 }}>
          {query.data.subscription === null ? <AppText>{t('subscription.none')}</AppText> : null}
          {query.data.subscription ? (
            <View style={{ gap: 8 }}>
              <AppText>
                {t('subscription.status')}: {query.data.subscription.status}
              </AppText>
              <AppText>
                {t('subscription.price')}: {formatInr(query.data.subscription.price_snapshot)}
              </AppText>
              <AppText>
                {t('subscription.trialEnds')}: {formatBusinessDate(query.data.subscription.trial_ends_at, locale)}
              </AppText>
              <AppText>
                {t('subscription.periodEnds')}: {formatBusinessDate(query.data.subscription.current_period_end, locale)}
              </AppText>
            </View>
          ) : null}
        </AppCard>
      ) : null}
      <AppText>{t('subscription.livePayment')}</AppText>
      <AppText muted>{t('subscription.synthetic')}</AppText>
      <AppText muted>{t('subscription.plansUnavailable')}</AppText>
      <AppText>{t('subscription.pendingKept')}</AppText>
    </AppScreen>
  );
}

function SubscriptionError({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const classified = error as ClassifiedError;
  if (classified.kind === 'subscription') {
    return <SubscriptionBlockedState />;
  }
  if (classified.kind === 'forbidden') {
    return <PermissionDeniedState />;
  }
  return <ErrorState onRetry={onRetry} />;
}
