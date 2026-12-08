import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { FormError } from '@/components/FormError';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { pinDigits, pinPairProblem, pinProblem } from '@/features/auth/pin';
import { readClassified } from '@/features/operations/operationsApi';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/** An owner's own PIN and recovery email. Both ask for the current PIN. */
export function SecurityScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { role } = useTenantScope();
  const user = useSessionStore((state) => state.user);
  const hasPin = useSessionStore((state) => state.hasPin);
  const applyUser = useSessionStore((state) => state.applyUser);
  const [current, setCurrent] = useState('');
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [email, setEmail] = useState('');
  const [emailPin, setEmailPin] = useState('');
  const [hint, setHint] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [pinNotice, setPinNotice] = useState('');
  const [emailNotice, setEmailNotice] = useState('');
  const changePin = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: '/me/pin', body: { current_pin: current, pin, pin_confirmation: again } }),
    onSuccess: () => {
      setCurrent('');
      setPin('');
      setAgain('');
      showSuccess(t('login.pinChanged'));
    },
  });
  const askCode = useMutation({
    mutationFn: async () => (await api.request<{ email_hint: string }>({ method: 'POST', path: '/me/recovery-email', body: { current_pin: emailPin, email: email.trim() } })).data,
    onSuccess: (data) => setHint(data.email_hint),
  });
  const confirm = useMutation({
    mutationFn: async () => (await api.request<{ email: string }>({ method: 'POST', path: '/me/recovery-email/confirm', body: { email_code: code } })).data,
    onSuccess: (data) => {
      if (user) applyUser({ ...user, email: data.email });
      setHint(null);
      setCode('');
      setEmail('');
      setEmailPin('');
      showSuccess(t('account.emailChanged'));
    },
  });
  const header = { title: t('account.security'), subtitle: t('account.securityHint'), fallback: '/(app)/more' as const, icon: 'lock' as const };
  if (role !== 'owner') return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  if (!hasPin) {
    // Only an app upgraded while signed in the old way. The first PIN comes from TransportPro support.
    return (
      <AppScreen header={header}>
        <AppText muted>{t('account.pinNotSetYet')}</AppText>
      </AppScreen>
    );
  }
  const savePin = () => {
    const problem = pinProblem(current) ?? pinPairProblem(pin, again);
    setPinNotice(problem ? t(problem) : '');
    if (!problem && !changePin.isPending) changePin.mutate();
  };
  const saveEmail = () => {
    const problem = hint !== null
      ? (code.length === 6 ? null : ('account.codeSix' as const))
      : !/^\S+@\S+\.\S+$/.test(email.trim()) ? ('validation.email' as const) : pinProblem(emailPin);
    setEmailNotice(problem ? t(problem) : '');
    if (problem) return;
    if (hint !== null) confirm.mutate();
    else askCode.mutate();
  };
  return (
    <AppScreen scroll header={header}>
      <AppCard style={{ gap: space.lg }}>
        <AppText variant="label">{t('login.changePin')}</AppText>
        <PinInput label={t('account.currentPin')} value={current} onChangeText={setCurrent} />
        <PinInput label={t('login.newPin')} value={pin} onChangeText={setPin} />
        <PinInput label={t('login.confirmPin')} value={again} onChangeText={setAgain} />
        <FormError text={pinNotice || readClassified(changePin.error)?.message || null} />
        <AppButton label={t('login.savePin')} loading={changePin.isPending} onPress={savePin} />
      </AppCard>
      <AppCard style={{ gap: space.lg }}>
        <AppText variant="label">{t('account.recoveryEmail')}</AppText>
        <AppText muted>{user?.email}</AppText>
        <AppText variant="caption" muted>{t('account.emailHelp')}</AppText>
        {hint === null ? (
          <>
            <AppInput label={t('account.newEmail')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} />
            <PinInput label={t('account.currentPin')} value={emailPin} onChangeText={setEmailPin} />
          </>
        ) : (
          <>
            <AppText muted>{t('account.codeSent', { email: hint })}</AppText>
            <AppInput label={t('account.code')} value={code} onChangeText={(next) => setCode(pinDigits(next))} keyboardType="number-pad" inputMode="numeric" maxLength={6} />
          </>
        )}
        <FormError text={emailNotice || readClassified(hint === null ? askCode.error : confirm.error)?.message || null} />
        <AppButton label={t(hint === null ? 'account.sendCode' : 'account.confirmCode')} variant="secondary" loading={askCode.isPending || confirm.isPending} onPress={saveEmail} />
      </AppCard>
    </AppScreen>
  );
}
