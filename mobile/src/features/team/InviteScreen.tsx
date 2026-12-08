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
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { PinInput } from '@/components/PinInput';
import { SelectInput } from '@/components/SelectInput';
import { showSuccess } from '@/components/Toast';
import { MobileInput } from '@/features/auth/MobileInput';
import { pinPairProblem, pinProblem } from '@/features/auth/pin';
import { fieldFormatError, masterMutationBlocked } from '@/features/masters/contract';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { AppLoginFields } from '@/features/team/AppLogin';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';

export function InviteScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const client = useQueryClient();
  const online = useConnectivityStore((state) => state.online);
  const hasPin = useSessionStore((state) => state.hasPin);
  const [name, setName] = useState('');
  const [mobile, setMobile] = useState('');
  const [email, setEmail] = useState('');
  const [role, setRole] = useState('office_staff');
  const [pin, setPin] = useState('');
  const [pinAgain, setPinAgain] = useState('');
  const [myPin, setMyPin] = useState('');
  const [notice, setNotice] = useState('');
  const guard = useUnsavedGuard([name, mobile, email, pin, pinAgain].some((value) => value !== ''));
  const sendOnce = useSendOnce();
  // A partner chooses their own PIN from an email; staff and drivers get theirs from the owner here.
  const owner = role === 'owner';
  const invite = useMutation({
    mutationFn: () => api.request<{ setup_email_sent?: boolean }>({
      method: 'POST',
      path: '/memberships/invite',
      body: {
        name: name.trim(),
        role,
        mobile: mobile.trim(),
        ...(email.trim() ? { email: email.trim() } : {}),
        ...(owner ? (hasPin ? { current_pin: myPin } : {}) : { pin, pin_confirmation: pinAgain }),
      },
    }),
    onSuccess: (response) => {
      showSuccess(t(response.data.setup_email_sent === true ? 'team.partnerEmailed' : response.data.setup_email_sent === false ? 'team.partnerNoEmail' : 'team.added'));
      void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team') });
      guard.leave(() => router.back());
    },
  });
  const fieldError = useServerErrors(invite.error, { name, mobile, email, role, pin, pin_confirmation: pinAgain, current_pin: myPin });
  const header = { title: t('team.add'), subtitle: t('team.ownerOnly'), fallback: '/(app)/team' as const, icon: 'team' as const };
  if (!authenticated || !permissions.includes('company.team.manage')) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const failure = invite.error as ClassifiedError | null;
  // Only a validation refusal names fields; other refusals carry details that are not wording.
  const problem = notice || (failure ? (failure.kind === 'validation' ? Object.values(failure.fieldErrors ?? {})[0]?.[0] : undefined) ?? failure.message : '');
  const submit = () => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    if (!name.trim() || !mobile.trim() || (owner && !email.trim())) {
      setNotice(t('validation.required'));
      return;
    }
    const format = fieldFormatError('mobile', mobile) ?? (email.trim() ? fieldFormatError('email', email) : null);
    const secret = owner ? (hasPin ? pinProblem(myPin) : null) : pinPairProblem(pin, pinAgain);
    if (format || secret) {
      setNotice(t((format ?? secret)!));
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
        <SelectInput required label={t('team.role')} error={fieldError('role')} value={role} onChange={(next) => { setRole(next); setNotice(''); }} clearable={false} options={['office_staff', 'driver', 'owner'].map((id) => ({ id, label: t(`team.role_${id}`) }))} />
        <MobileInput required value={mobile} onChangeText={setMobile} error={fieldError('mobile')} />
        <AppInput required={owner} label={t(owner ? 'saas.email' : 'team.emailOptional')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} error={fieldError('email')} />
        {owner && hasPin ? <PinInput required label={t('account.myPin')} value={myPin} onChangeText={setMyPin} error={fieldError('current_pin')} /> : null}
      </AppCard>
      {owner ? <InfoNote text={t('team.partnerNote')} /> : (
        <>
          <AppLoginFields
            on
            pin={pin}
            confirm={pinAgain}
            onPin={setPin}
            onConfirm={setPinAgain}
            mobile={mobile.trim()}
            error={fieldError('pin') ?? fieldError('pin_confirmation')}
          />
          <InfoNote text={t('team.noMessage')} />
        </>
      )}
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}
