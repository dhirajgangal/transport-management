import { useState } from 'react';
import { View } from 'react-native';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { saasApi, type Plan, type Subscription } from '@/api/saas';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

/** Opens a support ticket already filled in. Used wherever there is no self-service action. */
export function useAskSupport() {
  const router = useRouter();
  return (subject: string) => router.push({ pathname: '/(app)/support', params: { subject } });
}

/**
 * The plans on offer. A company that never subscribed may start the plan's trial. A paid one may
 * record a change request. Everything else goes to support: no payment is taken in the app.
 */
export function PlanList({ subscription, onStarted }: { subscription: Subscription | null; onStarted?: () => void }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const askSupport = useAskSupport();
  const once = useSendOnce();
  const { userId, companyId, role } = useTenantScope();
  const [chosen, setChosen] = useState<Plan | null>(null);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const plans = useQuery({ queryKey: tenantKey({ userId, companyId }, 'plans'), queryFn: () => saasApi.plans(api) });
  const owner = role === 'owner';
  const paid = Boolean(subscription?.billing_interval);

  const run = (path: string, body: Record<string, unknown>, done: string) =>
    once((release) => {
      setBusy(true);
      setProblem(null);
      void api
        .request({ method: 'POST', path, body })
        .then(async () => {
          showSuccess(done);
          await client.invalidateQueries();
          if (path === '/subscription/trial') onStarted?.();
        })
        .catch((error: ClassifiedError) => setProblem(error.message))
        .finally(() => {
          setBusy(false);
          release();
        });
    });

  if (plans.isLoading) return <SkeletonLoader rows={3} />;
  if (plans.isError) return <ErrorState onRetry={() => void plans.refetch()} />;

  return (
    <View style={{ gap: space.md }}>
      {plans.data?.length === 0 ? <InfoNote text={t('saas.noPlans')} /> : null}
      {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
      {plans.data?.map((plan) => {
        const version = plan.current_version;
        if (!version) return null;
        const current = subscription?.plan_id === plan.id;
        const limit = (value: number | null) => (value === null ? t('saas.unlimited') : String(value));
        return (
          <AppCard key={plan.id} variant="premium" style={{ gap: space.sm }}>
            <AppText variant="heading">{plan.name}</AppText>
            {current ? <AppText variant="caption" style={{ color: colors.primaryText }}>{t('saas.yourPlan')}</AppText> : null}
            <FactRows
              facts={[
                { label: t('saas.monthly'), value: formatInr(version.price_monthly) },
                { label: t('saas.yearly'), value: formatInr(version.price_yearly) },
                { label: t('saas.vehicles'), value: limit(version.limits.vehicles) },
                { label: t('saas.drivers'), value: limit(version.limits.drivers) },
                { label: t('saas.users'), value: limit(version.limits.users) },
              ]}
            />
            {!owner ? null : !subscription && version.trial_enabled && version.trial_days ? (
              <AppButton label={t('saas.startTrial', { days: version.trial_days })} loading={busy} onPress={() => setChosen(plan)} />
            ) : current ? null : paid ? (
              <AppButton label={t('saas.requestChange')} variant="secondary" loading={busy} onPress={() => run('/subscription/plan-change-requests', { plan_id: plan.id }, t('saas.changeRequested'))} />
            ) : (
              <AppButton label={t('saas.askAboutPlan')} variant="secondary" onPress={() => askSupport(t('saas.planSubject', { plan: plan.name }))} />
            )}
          </AppCard>
        );
      })}
      <ConfirmationDialog
        visible={chosen !== null}
        title={t('saas.trialConfirmTitle')}
        body={t('saas.trialConfirmBody', { plan: chosen?.name ?? '', days: chosen?.current_version?.trial_days ?? 0 })}
        confirmLabel={t('saas.trialConfirm')}
        onCancel={() => setChosen(null)}
        onConfirm={() => {
          const plan = chosen;
          setChosen(null);
          if (plan) run('/subscription/trial', { plan_id: plan.id }, t('saas.trialStarted'));
        }}
      />
    </View>
  );
}
