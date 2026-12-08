import { useEffect, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { FormError } from '@/components/FormError';
import { Illustration } from '@/components/Illustration';
import { InfoNote } from '@/components/InfoNote';
import { MobileInput } from '@/features/auth/MobileInput';
import { mobileOk } from '@/features/auth/pin';
import { MOBILE_KEY } from '@/features/auth/usePinSignIn';
import { readClassified } from '@/features/operations/operationsApi';
import { secureStore } from '@/security/secureStore';
import { space } from '@/theme/tokens';

/** An owner gets a reset link by email. Drivers and staff ask their owner for a new PIN. */
export function ForgotPinScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const [mobile, setMobile] = useState('');
  const [wrong, setWrong] = useState('');
  useEffect(() => {
    void secureStore.get(MOBILE_KEY).then((saved) => { if (saved) setMobile((current) => current || saved); }).catch(() => undefined);
  }, []);
  const send = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: '/auth/mobile/pin/forgot', body: { mobile: mobile.trim() }, allowDuringIdentityTransition: true }),
  });
  const submit = () => {
    if (!mobileOk(mobile)) {
      setWrong(t('validation.mobile'));
      return;
    }
    setWrong('');
    if (!send.isPending) send.mutate();
  };
  return (
    <AppScreen
      art="forgot"
      scroll
      header={{ title: t('pin.forgotLink'), fallback: '/login' }}
      footer={send.isSuccess
        ? <AppButton label={t('account.backToLogin')} onPress={() => router.dismissTo('/login')} />
        : <AppButton label={t('account.sendLink')} loading={send.isPending} onPress={submit} />}
    >
      {send.isSuccess ? (
        <>
          <Illustration scene="success" size="compact" />
          <InfoNote text={t('account.linkSent')} />
        </>
      ) : (
        <>
          <AppCard style={{ gap: space.lg }}>
            <MobileInput value={mobile} onChangeText={setMobile} onSubmitEditing={submit} error={wrong || undefined} />
            <FormError text={readClassified(send.error)?.message ?? null} />
          </AppCard>
          <InfoNote text={t('account.ownerRecovery')} />
        </>
      )}
      <InfoNote text={t('account.staffAsk')} />
    </AppScreen>
  );
}
