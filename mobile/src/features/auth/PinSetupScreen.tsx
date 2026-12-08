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
import { InfoNote } from '@/components/InfoNote';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { pinDigits, pinPairProblem } from '@/features/auth/pin';
import { readClassified } from '@/features/operations/operationsApi';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/**
 * An owner who still signs in with a password: verify the recovery email, then choose a PIN. "Later"
 * keeps them working if the email cannot be reached today.
 */
export function PinSetupScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const user = useSessionStore((state) => state.user);
  const finish = useSessionStore((state) => state.finishPinSetup);
  const [email, setEmail] = useState(user?.email ?? '');
  const [hint, setHint] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [notice, setNotice] = useState('');
  const send = useMutation({
    mutationFn: async () => (await api.request<{ email_hint: string }>({ method: 'POST', path: '/me/pin/email-code', body: { email: email.trim() } })).data,
    onSuccess: (data) => setHint(data.email_hint),
  });
  const save = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: '/me/pin', body: { email_code: code, pin, pin_confirmation: again } }),
    onSuccess: () => {
      showSuccess(t('account.pinReady'));
      finish(true);
      router.replace('/(app)/home');
    },
  });
  const submit = () => {
    if (hint === null) {
      if (!/^\S+@\S+\.\S+$/.test(email.trim())) {
        setNotice(t('validation.email'));
        return;
      }
      setNotice('');
      if (!send.isPending) send.mutate();
      return;
    }
    const problem = code.length !== 6 ? ('account.codeSix' as const) : pinPairProblem(pin, again);
    if (problem) {
      setNotice(t(problem));
      return;
    }
    setNotice('');
    if (!save.isPending) save.mutate();
  };
  const failure = notice || readClassified(hint === null ? send.error : save.error)?.message || null;
  return (
    <AppScreen
      scroll
      header={{ title: t('account.setupTitle'), subtitle: t('account.setupSubtitle'), icon: 'lock' }}
      footer={
        <>
          <AppButton label={t(hint === null ? 'account.sendCode' : 'login.savePin')} loading={send.isPending || save.isPending} onPress={submit} />
          <AppButton label={t('account.later')} variant="ghost" onPress={() => { finish(false); router.replace('/(app)/home'); }} />
        </>
      }
    >
      <AppCard style={{ gap: space.lg }}>
        {hint === null ? (
          <AppInput label={t('saas.email')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} autoComplete="email" />
        ) : (
          <>
            <AppText muted>{t('account.codeSent', { email: hint })}</AppText>
            <AppInput label={t('account.code')} value={code} onChangeText={(next) => setCode(pinDigits(next))} keyboardType="number-pad" inputMode="numeric" maxLength={6} />
            <PinInput label={t('login.newPin')} value={pin} onChangeText={setPin} />
            <PinInput label={t('login.confirmPin')} value={again} onChangeText={setAgain} onSubmitEditing={submit} />
          </>
        )}
        <FormError text={failure} />
      </AppCard>
      <InfoNote text={t('account.pinForLogin')} />
    </AppScreen>
  );
}
