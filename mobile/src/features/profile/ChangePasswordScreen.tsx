import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { PasswordInput } from '@/components/PasswordInput';
import { showSuccess } from '@/components/Toast';
import { mutationRefusedOffline } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/** The server keeps this session and signs the account out everywhere else. Online only. */
export function ChangePasswordScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [again, setAgain] = useState('');
  const [notice, setNotice] = useState('');
  const save = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: '/me/password', body: { current_password: current, password: next, password_confirmation: again } }),
    // Nothing typed here is kept once the request settles.
    gcTime: 0,
    onSuccess: () => {
      showSuccess(t('password.done'));
      router.back();
    },
  });
  const fieldError = useServerErrors(save.error, { current_password: current, password: next, password_confirmation: again });
  const press = () => {
    setNotice('');
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    if (!current || !next || !again) return setNotice(t('validation.required'));
    if (next !== again) return setNotice(t('password.mismatch'));
    save.mutate();
  };
  const failure = readClassified(save.error);
  const problem = notice || (failure ? Object.values(failure.fieldErrors).flat()[0] ?? failure.message : '');
  return (
    <RequiredCheck notice={notice}>
    <AppScreen art="reset" scroll header={{ title: t('profile.password'), subtitle: t('password.subtitle'), fallback: '/(app)/profile', icon: 'lock' }}>
      <AppCard style={{ gap: space.md }}>
        <PasswordInput required label={t('password.current')} value={current} onChangeText={setCurrent} error={fieldError('current_password')} />
        <PasswordInput required label={t('password.next')} value={next} onChangeText={setNext} error={fieldError('password')} />
        <PasswordInput required label={t('password.confirm')} value={again} onChangeText={setAgain} error={fieldError('password_confirmation')} />
        {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{String(problem)}</AppText> : null}
        <AppButton label={t('password.save')} loading={save.isPending} onPress={press} />
      </AppCard>
    </AppScreen>
    </RequiredCheck>
  );
}
