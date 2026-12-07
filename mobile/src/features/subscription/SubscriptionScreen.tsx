import { useQuery } from '@tanstack/react-query';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { saasApi, type PlanLimits, type Subscription } from '@/api/saas';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StateCard } from '@/components/StateCard';
import { StatusBadge } from '@/components/StatusBadge';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { PlanList, useAskSupport } from '@/features/subscription/PlanList';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';
import { formatBusinessDate, formatInr } from '@/utils/money';

const EXPIRED = ['trial_expired', 'expired', 'cancelled', 'suspended', 'past_due', 'pending_payment'];

/** Whole days left, never below zero. */
export function daysLeft(iso: string | null, now = Date.now()): number | null {
  const end = iso ? Date.parse(iso) : NaN;
  return Number.isNaN(end) ? null : Math.max(0, Math.ceil((end - now) / 86_400_000));
}

/** Free access that is running now: nothing to pay, renew or buy. */
export function isFreeAccess(subscription: Subscription | null): boolean {
  return subscription?.access_type === 'lifetime' || subscription?.access_type === 'complimentary';
}

export function SubscriptionScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const askSupport = useAskSupport();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const canRead = authenticated && (role === 'owner' || permissions.includes('subscription.read'));
  const scope = { userId, companyId };
  const current = useQuery({ queryKey: tenantKey(scope, 'subscription-current'), enabled: canRead, queryFn: () => saasApi.current(api), retry: false });
  const usage = useQuery({ queryKey: tenantKey(scope, 'subscription-usage'), enabled: canRead, queryFn: () => saasApi.usage(api), retry: false });
  const invoices = useQuery({ queryKey: tenantKey(scope, 'subscription-invoices'), enabled: canRead, queryFn: () => saasApi.invoices(api), retry: false });
  const subscription = current.data?.subscription ?? null;
  const error = current.error as ClassifiedError | null;

  return (
    <AppScreen art="subscription" scroll header={{ title: t('subscription.title'), subtitle: t('subscription.subtitle'), icon: 'subscription' }}>
      {!canRead ? <StateCard icon="lock" title={t('subscription.title')} body={t('subscription.driverBlocked')} /> : null}
      {canRead && current.isLoading ? <SkeletonLoader variant="detail" rows={2} /> : null}
      {canRead && error ? (error.kind === 'forbidden' ? <PermissionDeniedState /> : <ErrorState onRetry={() => void current.refetch()} />) : null}
      {canRead && current.data ? (
        <View style={{ gap: space.md }}>
          {subscription ? <StatusCard subscription={subscription} /> : <StateCard icon="subscription" title={t('saas.noSubscriptionTitle')} body={t('saas.noSubscriptionBody')} />}
          {subscription && EXPIRED.includes(subscription.status) ? <StateCard icon="lock" tone="error" title={t(subscription.is_complimentary ? 'freeAccess.endedTitle' : 'saas.expiredTitle')} body={t(subscription.is_complimentary ? 'freeAccess.endedBody' : 'saas.expiredBody')} /> : null}
          {subscription ? <EndingSoon subscription={subscription} /> : null}
          {subscription && role === 'owner' && !isFreeAccess(subscription) ? (
            <AppButton label={t('saas.requestRenewal')} variant={EXPIRED.includes(subscription.status) ? 'primary' : 'secondary'} onPress={() => askSupport(t('saas.renewalSubject', { plan: subscription.plan_name ?? '' }))} />
          ) : null}

          {usage.data ? (
            <>
              <SectionHeader title={t('saas.usage')} />
              <AppCard style={{ gap: space.md }}>
                {(['vehicles', 'drivers', 'users'] as (keyof PlanLimits)[]).map((key) => {
                  const used = usage.data.usage[key] ?? 0;
                  const limit = usage.data.limits[key];
                  const full = limit !== null && used >= limit;
                  return (
                    <View key={key} style={{ gap: space.xs }}>
                      <AppText>{t(`saas.${key as 'vehicles' | 'drivers' | 'users'}`)}: {used} / {limit === null ? t('saas.unlimited') : limit}</AppText>
                      {limit !== null ? (
                        <View style={{ height: 8, borderRadius: radius.tile, backgroundColor: colors.soft }}>
                          <View style={{ height: 8, borderRadius: radius.tile, width: `${Math.min(100, limit === 0 ? 100 : (used / limit) * 100)}%`, backgroundColor: full ? colors.error : colors.primaryText }} />
                        </View>
                      ) : null}
                      {full ? <AppText variant="caption" style={{ color: colors.error }}>{t('saas.limitReached')}</AppText> : null}
                    </View>
                  );
                })}
              </AppCard>
            </>
          ) : null}

          {isFreeAccess(subscription) ? null : (
            <>
              <SectionHeader title={t('saas.plans')} />
              <PlanList subscription={subscription} />
            </>
          )}

          <SectionHeader title={t('saas.invoices')} />
          {invoices.isError ? <ErrorState onRetry={() => void invoices.refetch()} /> : null}
          {invoices.data?.length === 0 ? <InfoNote text={t('saas.noInvoices')} /> : null}
          {invoices.data?.length ? (
            <ListGroup>
              {invoices.data.map((invoice) => (
                <ListItem
                  key={invoice.uuid}
                  icon="document"
                  title={invoice.invoice_number}
                  subtitle={`${formatInr(invoice.total)} · ${formatBusinessDate(invoice.issued_at, locale)}`}
                  right={<StatusBadge label={valueLabel(t, invoice.status)} tone={statusTone(invoice.status)} />}
                />
              ))}
            </ListGroup>
          ) : null}
        </View>
      ) : null}
      {isFreeAccess(subscription) ? null : <InfoNote text={t('subscription.livePayment')} />}
      {role !== 'driver' ? <AppButton label={t('saas.support')} variant="secondary" onPress={() => router.push('/(app)/support')} /> : null}
      <InfoNote text={t('subscription.pendingKept')} />
    </AppScreen>
  );
}

/** The last week of a trial or paid period. Seven days matches the server's first expiry reminder. */
function EndingSoon({ subscription }: { subscription: Subscription }) {
  const { t } = useTranslation();
  const trial = subscription.status === 'trial_active';
  const left = daysLeft(trial ? subscription.trial_ends_at : subscription.current_period_end);
  if ((!trial && subscription.status !== 'active') || left === null || left > 7) return null;
  const free = subscription.is_complimentary === true;
  return <StateCard icon="subscription" tone="primary" title={t(free ? 'freeAccess.ending' : trial ? 'ending.trial' : 'ending.plan', { days: left })} body={t(free ? 'freeAccess.endingBody' : 'ending.body')} />;
}

function StatusCard({ subscription }: { subscription: Subscription }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const trial = subscription.status === 'trial_active' || subscription.status === 'trial_expired';
  const end = trial ? subscription.trial_ends_at : subscription.current_period_end;
  const left = daysLeft(end);
  const free = subscription.is_complimentary === true;
  const lifetime = subscription.access_type === 'lifetime';
  return (
    <AppCard variant="premium" style={{ gap: space.md }}>
      <AppText variant="heading">{subscription.plan_name ?? t('subscription.title')}</AppText>
      <StatusBadge
        label={isFreeAccess(subscription) ? t(lifetime ? 'freeAccess.lifetime' : 'freeAccess.complimentary') : valueLabel(t, subscription.status)}
        tone={statusTone(subscription.status)}
      />
      <FactRows
        facts={[
          { label: trial ? t('subscription.trialEnds') : t('subscription.periodEnds'), value: lifetime ? t('freeAccess.never') : formatBusinessDate(end, locale) },
          ...(left === null ? [] : [{ label: t('saas.daysLeft'), value: String(left) }]),
          ...(trial ? [] : [{ label: t('subscription.price'), value: free ? t('freeAccess.free') : formatInr(subscription.price_snapshot) }]),
        ]}
      />
    </AppCard>
  );
}
