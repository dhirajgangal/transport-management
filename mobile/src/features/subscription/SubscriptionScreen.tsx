import { useQuery } from '@tanstack/react-query';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { getSubscriptionCurrent } from '@/api/auth';
import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { KitIcon } from '@/components/KitIcon';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StateCard } from '@/components/StateCard';
import { StatusBadge } from '@/components/StatusBadge';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space } from '@/theme/tokens';
import { formatBusinessDate, formatInr } from '@/utils/money';

export function SubscriptionScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const canRead = authenticated && (role === 'owner' || permissions.includes('subscription.read'));
  const query = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'subscription-current'),
    enabled: canRead,
    queryFn: async () => (await getSubscriptionCurrent(api)).data,
    retry: false,
  });
  const subscription = query.data?.subscription;

  return (
    <AppScreen scroll header={{ title: t('subscription.title'), subtitle: t('subscription.subtitle'), icon: 'subscription' }}>
      {!canRead ? <StateCard icon="lock" title={t('subscription.title')} body={t('subscription.driverBlocked')} /> : null}
      {canRead && query.isLoading ? <SkeletonLoader variant="detail" rows={2} /> : null}
      {canRead && query.isError ? <SubscriptionError error={query.error} onRetry={() => void query.refetch()} /> : null}
      {canRead && query.data && subscription === null ? <StateCard icon="subscription" title={t('subscription.title')} body={t('subscription.none')} /> : null}
      {canRead && subscription ? (
        <AppCard style={{ gap: space.md }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.md }}>
            <View style={{ width: 56, height: 56, borderRadius: radius.card, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
              <KitIcon name="subscription" size={26} color={colors.primaryText} />
            </View>
            <View style={{ flex: 1, gap: space.xs }}>
              <AppText variant="caption" muted>{t('subscription.status')}</AppText>
              <StatusBadge label={valueLabel(t, subscription.status)} tone={statusTone(subscription.status)} />
            </View>
          </View>
          <FactRows
            facts={[
              { label: t('subscription.price'), value: formatInr(subscription.price_snapshot) },
              { label: t('subscription.trialEnds'), value: formatBusinessDate(subscription.trial_ends_at, locale) },
              { label: t('subscription.periodEnds'), value: formatBusinessDate(subscription.current_period_end, locale) },
            ]}
          />
        </AppCard>
      ) : null}
      <View style={{ gap: layout.stackGap }}>
        <InfoNote text={t('subscription.livePayment')} />
        <InfoNote text={t('subscription.plansUnavailable')} />
        <InfoNote text={t('subscription.pendingKept')} />
      </View>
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
