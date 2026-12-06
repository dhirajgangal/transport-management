import { useState } from 'react';
import { View } from 'react-native';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { saasApi } from '@/api/saas';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { InfoNote } from '@/components/InfoNote';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { PlanList } from '@/features/subscription/PlanList';
import { openFreshHome } from '@/navigation/reset';
import { useSessionStore } from '@/stores/sessionStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/** After registration: where the company is, then its free trial. Both can be done later. */
export function OnboardingScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const once = useSendOnce();
  const companyName = useSessionStore((state) => state.active?.company.name);
  const { userId, companyId, role, authenticated } = useTenantScope();
  const [step, setStep] = useState<1 | 2>(1);
  const [city, setCity] = useState('');
  const [address, setAddress] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const current = useQuery({ queryKey: tenantKey({ userId, companyId }, 'subscription-current'), enabled: authenticated && role === 'owner', queryFn: () => saasApi.current(api), retry: false });

  const saveProfile = () =>
    once((release) => {
      const body = { ...(city.trim() ? { city: city.trim() } : {}), ...(address.trim() ? { address: address.trim() } : {}) };
      if (Object.keys(body).length === 0) {
        setStep(2);
        release();
        return;
      }
      setBusy(true);
      setProblem(null);
      void api
        .request({ method: 'PATCH', path: '/company', body })
        .then(() => setStep(2))
        .catch((error: ClassifiedError) => setProblem(error.message))
        .finally(() => {
          setBusy(false);
          release();
        });
    });

  const dashboard = () => openFreshHome(router);

  return (
    <AppScreen
      art="welcome"
      scroll
      header={{ title: t('saas.onboardingTitle'), subtitle: companyName }}
      footer={step === 1 ? <AppButton label={t('common.continue')} loading={busy} onPress={saveProfile} /> : <AppButton label={t('saas.goDashboard')} variant={current.data?.subscription ? 'primary' : 'secondary'} onPress={dashboard} />}
    >
      {role !== 'owner' ? (
        <PermissionDeniedState />
      ) : (
        <View style={{ gap: space.md }}>
          <AppText muted>{t('saas.step', { step })}</AppText>
          {step === 1 ? (
            <AppCard style={{ gap: space.lg }}>
              <AppText variant="heading">{t('saas.profileStep')}</AppText>
              <AppInput label={t('saas.city')} value={city} onChangeText={setCity} />
              <AppInput label={t('saas.address')} value={address} onChangeText={setAddress} multiline />
              {problem ? <AppText style={{ color: colors.error }}>{problem}</AppText> : null}
            </AppCard>
          ) : (
            <>
              <AppText variant="heading">{t('saas.planStep')}</AppText>
              <InfoNote text={t(!current.data?.subscription ? 'saas.trialStepNote' : current.data.subscription.status === 'trial_active' ? 'saas.trialStarted' : 'saas.expiredBody')} />
              {current.data ? <PlanList subscription={current.data.subscription} onStarted={dashboard} /> : null}
            </>
          )}
        </View>
      )}
    </AppScreen>
  );
}
