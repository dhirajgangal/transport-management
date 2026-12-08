import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { FactRows } from '@/components/FactRows';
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
import { hasOwnerLogin, ownerAccessOf, ownerSavedKey } from '@/features/team/OwnerAccess';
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
  // An existing partner or driver is chosen instead of typing the same person again.
  const [picked, setPicked] = useState('');
  const guard = useUnsavedGuard([name, mobile, email, pin, pinAgain, picked].some((value) => value !== ''));
  const sendOnce = useSendOnce();
  // A partner chooses their own PIN from an email; staff and drivers get theirs from the owner here.
  const owner = role === 'owner';
  const source = owner ? 'partners' : role === 'driver' ? 'drivers' : null;
  const records = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'team-records', source ?? 'none'),
    enabled: authenticated && permissions.includes('company.team.manage') && source !== null,
    retry: false,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, Record<string, unknown>[]>>({ method: 'GET', path: `/${source}?per_page=100`, signal });
      const rows = response.data[source ?? ''] ?? [];
      // Only records that can still be given a login.
      return rows.filter((row) => (source === 'partners' ? !hasOwnerLogin(ownerAccessOf(row)) : row.login_state !== 'pin'));
    },
  });
  const record = (records.data ?? []).find((row) => String(row.id) === picked) ?? null;
  const detail = (key: string) => String(record?.[key] ?? '');
  const incomplete = record !== null && (!detail('mobile') || (owner && !detail('email')));
  const invite = useMutation({
    mutationFn: () => {
      const secret = owner ? (hasPin ? { current_pin: myPin } : {}) : { pin, pin_confirmation: pinAgain };
      if (record) {
        return api.request<{ setup_email_sent?: boolean }>({ method: 'POST', path: owner ? `/partners/${picked}/owner-access` : `/drivers/${picked}/pin`, body: secret });
      }
      return api.request<{ setup_email_sent?: boolean }>({
        method: 'POST',
        path: '/memberships/invite',
        body: { name: name.trim(), role, mobile: mobile.trim(), ...(email.trim() ? { email: email.trim() } : {}), ...secret },
      });
    },
    onSuccess: (response) => {
      showSuccess(t(owner ? ownerSavedKey(response.data.setup_email_sent) : 'team.added'));
      void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team') });
      void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team-records', source ?? 'none') });
      if (record && source) void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', source, Number(picked)) });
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
    if (!record && (!name.trim() || !mobile.trim() || (owner && !email.trim()))) {
      setNotice(t('validation.required'));
      return;
    }
    if (incomplete) {
      setNotice(t('access.completeRecord'));
      return;
    }
    const format = record ? null : fieldFormatError('mobile', mobile) ?? (email.trim() ? fieldFormatError('email', email) : null);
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
        <SelectInput required label={t('team.role')} error={fieldError('role')} value={role} onChange={(next) => { setRole(next); setPicked(''); setNotice(''); invite.reset(); }} clearable={false} options={['office_staff', 'driver', 'owner'].map((id) => ({ id, label: t(`team.role_${id}`) }))} />
        {source && (records.data?.length ?? 0) > 0 ? (
          <>
            <SelectInput label={t(owner ? 'access.existingPartner' : 'access.existingDriver')} value={picked} onChange={(next) => { setPicked(next); setNotice(''); invite.reset(); }} searchable options={(records.data ?? []).map((row) => ({ id: String(row.id), label: String(row.name ?? '') }))} />
            {record ? null : <AppText variant="caption" muted>{t('access.pickHelp')}</AppText>}
          </>
        ) : null}
        {record ? (
          <>
            <FactRows facts={[
              { label: t('masters.name'), value: detail('name') },
              { label: t('login.mobile'), value: detail('mobile') || '—' },
              ...(owner ? [{ label: t('masters.email'), value: detail('email') || '—' }] : []),
            ]} />
            {incomplete ? (
              <>
                <AppText muted>{t('access.completeRecord')}</AppText>
                <AppButton label={t('access.openRecord')} variant="secondary" onPress={() => router.push(`/(app)/${source}/${picked}/edit` as '/(app)/team')} />
              </>
            ) : null}
          </>
        ) : (
          <>
            <AppInput required label={t('masters.name')} value={name} onChangeText={setName} error={fieldError('name')} />
            <MobileInput required value={mobile} onChangeText={setMobile} error={fieldError('mobile')} />
            <AppInput required={owner} label={t(owner ? 'saas.email' : 'team.emailOptional')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} error={fieldError('email')} />
          </>
        )}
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
            mobile={record ? detail('mobile') : mobile.trim()}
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
