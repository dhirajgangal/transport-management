import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { FormError } from '@/components/FormError';
import { Illustration } from '@/components/Illustration';
import { InfoNote } from '@/components/InfoNote';
import { readClassified } from '@/features/operations/operationsApi';
import { space } from '@/theme/tokens';

/**
 * An owner or co-owner gets a reset link at their registered email. Staff and drivers ask their owner.
 * The answer is the same for every address, so it never says whether an account exists.
 */
export function ForgotPinScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [wrong, setWrong] = useState('');
  const send = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: '/auth/mobile/pin/forgot', body: { email: email.trim() }, allowDuringIdentityTransition: true }),
  });
  const submit = () => {
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) {
      setWrong(t('validation.email'));
      return;
    }
    setWrong('');
    if (!send.isPending) send.mutate();
  };
  const back = () => router.dismissTo('/login');
  return (
    <AppScreen
      art="forgot"
      scroll
      header={{ title: t('pin.forgotLink'), fallback: '/login' }}
      footer={send.isSuccess ? <AppButton label={t('account.backToLogin')} onPress={back} /> : (
        <>
          <AppButton label={t('account.sendLink')} loading={send.isPending} onPress={submit} />
          <AppButton label={t('account.backToLogin')} variant="ghost" onPress={back} />
        </>
      )}
    >
      {send.isSuccess ? (
        <>
          <Illustration scene="success" size="compact" />
          <InfoNote text={t('account.linkSent')} />
        </>
      ) : (
        <AppCard style={{ gap: space.lg }}>
          <AppInput
            label={t('account.registeredEmail')}
            value={email}
            onChangeText={(next) => { setEmail(next); setWrong(''); }}
            keyboardType="email-address"
            inputMode="email"
            textContentType="emailAddress"
            autoComplete="email"
            autoCapitalize="none"
            autoCorrect={false}
            maxLength={255}
            returnKeyType="send"
            onSubmitEditing={submit}
            error={wrong || undefined}
          />
          <FormError text={readClassified(send.error)?.message ?? null} />
        </AppCard>
      )}
      <InfoNote text={t('account.staffAsk')} />
      <InfoNote text={t('account.supportHelp')} />
    </AppScreen>
  );
}
