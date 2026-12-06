import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { InfoNote } from '@/components/InfoNote';
import { PasswordInput } from '@/components/PasswordInput';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { showSuccess } from '@/components/Toast';
import { fieldFormatError, masterMutationBlocked } from '@/features/masters/contract';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';

export function InviteScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const client = useQueryClient();
  const online = useConnectivityStore((state) => state.online);
  const [name, setName] = useState('');
  const [contact, setContact] = useState('');
  const [role, setRole] = useState('office_staff');
  const [password, setPassword] = useState('');
  const [notice, setNotice] = useState('');
  const guard = useUnsavedGuard([name, contact, password].some((value) => value !== ''));
  const sendOnce = useSendOnce();
  const isEmail = contact.includes('@');
  const invite = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: '/memberships/invite',
      body: { name: name.trim(), role, password, [isEmail ? 'email' : 'mobile']: contact.trim() },
    }),
    onSuccess: () => {
      showSuccess(t('team.added'));
      void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team') });
      guard.leave(() => router.back());
    },
  });
  const reach = isEmail ? 'email' : 'mobile';
  const fieldError = useServerErrors(invite.error, { name, [reach]: contact, role, password });
  const header = { title: t('team.add'), subtitle: t('team.ownerOnly'), fallback: '/(app)/team' as const, icon: 'team' as const };
  if (!authenticated || !permissions.includes('company.team.manage')) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const failure = invite.error as ClassifiedError | null;
  const problem = notice || (failure ? Object.values(failure.fieldErrors ?? {})[0]?.[0] ?? failure.message : '');
  const submit = () => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    if (!name.trim() || !contact.trim() || !password) {
      setNotice(t('validation.required'));
      return;
    }
    const format = fieldFormatError(isEmail ? 'email' : 'mobile', contact);
    if (format) {
      setNotice(t(format));
      return;
    }
    setNotice('');
    sendOnce((done) => invite.mutate(undefined, { onSettled: done }));
  };
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      art="team"
      scroll
      header={header}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={t('team.add')} trailing="›" loading={invite.isPending} onPress={submit} />
        </>
      }
    >
      <AppCard style={{ gap: layout.stackGap }}>
        <AppInput required label={t('masters.name')} value={name} onChangeText={setName} error={fieldError('name')} />
        <AppInput required label={t('team.contact')} value={contact} onChangeText={setContact} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} error={fieldError(reach)} />
        <SelectInput required label={t('team.role')} error={fieldError('role')} value={role} onChange={setRole} clearable={false} options={['office_staff', 'driver', 'owner'].map((id) => ({ id, label: t(`team.role_${id}`) }))} />
        <PasswordInput required label={t('masters.password')} value={password} onChangeText={setPassword} error={fieldError('password')} />
      </AppCard>
      <InfoNote text={t('team.noMessage')} />
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}
