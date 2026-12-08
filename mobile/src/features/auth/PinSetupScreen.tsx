import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { FormError } from '@/components/FormError';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { pinPairProblem, pinProblem } from '@/features/auth/pin';
import { readClassified } from '@/features/operations/operationsApi';
import { useLogout } from '@/features/profile/useLogout';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/**
 * After a temporary PIN: the person chooses their own before anything else opens. The server refuses
 * every other request until then, so there is no "later" here, only signing out.
 */
export function PinSetupScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const logout = useLogout();
  const active = useSessionStore((state) => state.active);
  const memberships = useSessionStore((state) => state.memberships);
  const finish = useSessionStore((state) => state.finishPinSetup);
  const company = active ?? memberships[0];
  const [temporary, setTemporary] = useState('');
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [notice, setNotice] = useState('');
  const save = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: '/me/pin/migrate',
      body: { temporary_pin: temporary, pin, pin_confirmation: again, company_id: company?.company.id },
    }),
    onSuccess: async () => {
      await finish();
      showSuccess(t('account.pinReady'));
      router.replace('/(app)/home');
    },
  });
  const submit = () => {
    const problem = pinProblem(temporary) ?? pinPairProblem(pin, again);
    setNotice(problem ? t(problem) : '');
    if (!problem && !save.isPending) save.mutate();
  };
  const refused = readClassified(save.error);
  return (
    <AppScreen
      scroll
      header={{ title: t('account.setupTitle'), subtitle: t('account.setupSubtitle'), icon: 'lock', back: false }}
      footer={
        <>
          <AppButton label={t('login.savePin')} loading={save.isPending} onPress={submit} />
          <AppButton label={t('common.logout')} variant="ghost" onPress={logout.request} />
        </>
      }
    >
      <AppCard style={{ gap: space.lg }}>
        <PinInput label={t('account.temporaryPin')} value={temporary} onChangeText={setTemporary} autoFocus />
        <PinInput label={t('login.newPin')} value={pin} onChangeText={setPin} />
        <PinInput label={t('login.confirmPin')} value={again} onChangeText={setAgain} onSubmitEditing={submit} />
        <FormError text={notice || (refused?.code === 'password_invalid' ? t('account.temporaryWrong') : refused?.message) || null} />
      </AppCard>
      {logout.dialog}
    </AppScreen>
  );
}
