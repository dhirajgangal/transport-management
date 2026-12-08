import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { FormError } from '@/components/FormError';
import { InfoNote } from '@/components/InfoNote';
import { PasswordInput } from '@/components/PasswordInput';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { MobileInput } from '@/features/auth/MobileInput';
import { mobileOk, pinPairProblem } from '@/features/auth/pin';
import { MOBILE_KEY } from '@/features/auth/usePinSignIn';
import { readClassified } from '@/features/operations/operationsApi';
import { secureStore } from '@/security/secureStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/**
 * The one-time move from email and password to mobile number and PIN. The password is asked again;
 * no email is sent. "Later" keeps working on the old sign-in, for someone who cannot recall it now.
 */
export function PinSetupScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const memberships = useSessionStore((state) => state.memberships);
  const finish = useSessionStore((state) => state.finishPinSetup);
  const company = active ?? memberships[0];
  const registered = user?.mobile && mobileOk(user.mobile) ? user.mobile : null;
  const [mobile, setMobile] = useState('');
  const [password, setPassword] = useState('');
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [notice, setNotice] = useState('');
  const save = useMutation({
    mutationFn: async () => (await api.request<{ mobile: string }>({
      method: 'POST',
      path: '/me/pin/migrate',
      body: { password, pin, pin_confirmation: again, company_id: company?.company.id, ...(registered ? {} : { mobile: mobile.trim() }) },
    })).data,
    onSuccess: async (data) => {
      await secureStore.set(MOBILE_KEY, data.mobile).catch(() => undefined);
      await finish(true);
      showSuccess(t('account.pinReady'));
      router.replace('/(app)/home');
    },
  });
  const submit = () => {
    const problem = !registered && !mobileOk(mobile) ? ('validation.mobile' as const)
      : password === '' ? ('validation.required' as const)
        : pinPairProblem(pin, again);
    setNotice(problem ? t(problem) : '');
    if (!problem && !save.isPending) save.mutate();
  };
  return (
    <AppScreen
      scroll
      header={{ title: t('account.setupTitle'), subtitle: t('account.setupSubtitle'), icon: 'lock' }}
      footer={
        <>
          <AppButton label={t('login.savePin')} loading={save.isPending} onPress={submit} />
          <AppButton label={t('account.later')} variant="ghost" onPress={() => { void finish(false); router.replace('/(app)/home'); }} />
        </>
      }
    >
      <AppCard style={{ gap: space.lg }}>
        {registered ? (
          <AppText>{t('login.usesNumber', { mobile: registered })}</AppText>
        ) : (
          <MobileInput value={mobile} onChangeText={setMobile} />
        )}
        <PasswordInput label={t('account.currentPassword')} value={password} onChangeText={setPassword} textContentType="password" />
        <PinInput label={t('login.newPin')} value={pin} onChangeText={setPin} />
        <PinInput label={t('login.confirmPin')} value={again} onChangeText={setAgain} onSubmitEditing={submit} />
        <FormError text={notice || readClassified(save.error)?.message || null} />
      </AppCard>
      <InfoNote text={t(company?.role === 'owner' ? 'account.recoveryLater' : 'account.staffAsk')} />
    </AppScreen>
  );
}
