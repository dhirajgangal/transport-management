import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { PinInput } from '@/components/PinInput';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { pinProblem } from '@/features/auth/pin';
import { masterMutationBlocked } from '@/features/masters/contract';
import { AppLoginCard } from '@/features/team/AppLogin';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

const ROLES = ['owner', 'office_staff', 'driver'] as const;
type Role = (typeof ROLES)[number];
type Member = { id: number; name: string | null; email: string | null; mobile: string | null; role: Role; status: 'active' | 'invited' | 'suspended'; is_self: boolean; has_pin?: boolean; login_state?: string; partner_id?: number | null };

/** Owners see and manage every member; others see their own access and what each role may do. */
export function TeamScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const online = useConnectivityStore((state) => state.online);
  const { userId, companyId, permissions, authenticated, role } = useTenantScope();
  const user = useSessionStore((state) => state.user);
  const manage = permissions.includes('company.team.manage');
  const [chosen, setChosen] = useState<Member | null>(null);
  const [nextRole, setNextRole] = useState<Role>('driver');
  const [confirm, setConfirm] = useState<'role' | 'revoke' | null>(null);
  const [notice, setNotice] = useState('');
  const [myPin, setMyPin] = useState('');
  const hasPin = useSessionStore((state) => state.hasPin);
  // Changing who owns the company asks for the owner's PIN again.
  const needsPin = hasPin && (chosen?.role === 'owner' || nextRole === 'owner');
  const proof = needsPin ? { current_pin: myPin } : {};
  const membersKey = tenantKey({ userId, companyId }, 'team');
  const members = useQuery({
    queryKey: membersKey,
    enabled: authenticated && manage,
    queryFn: async ({ signal }) => (await api.request<{ members: Member[] }>({ method: 'GET', path: '/memberships/team', signal })).data.members,
    retry: false,
  });
  const change = useMutation({
    mutationFn: (action: 'role' | 'revoke') => action === 'role'
      ? api.request({ method: 'PATCH', path: `/memberships/${chosen?.id}`, body: { role: nextRole, ...proof } })
      : api.request({ method: 'DELETE', path: `/memberships/${chosen?.id}`, ...(needsPin ? { body: proof } : {}) }),
    onSuccess: async (_data, action) => {
      setChosen(null);
      showSuccess(t(action === 'role' ? 'team.roleSaved' : 'team.revoked'));
      await client.invalidateQueries({ queryKey: membersKey });
    },
  });
  const header = { title: t('team.title'), subtitle: t('team.subtitle'), fallback: '/(app)/more' as const, icon: 'team' as const };
  if (!authenticated || !permissions.includes('company.team.read')) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const open = (member: Member) => {
    change.reset();
    setNotice('');
    setMyPin('');
    setNextRole(member.role);
    setChosen(member);
  };
  const ask = (action: 'role' | 'revoke') => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    const problem = needsPin ? pinProblem(myPin) : null;
    if (problem) {
      setNotice(t(problem));
      return;
    }
    setNotice('');
    setConfirm(action);
  };
  const others = (members.data ?? []).filter((member) => !member.is_self);
  const failure = notice || readClassified(change.error)?.message;
  return (
    <AppScreen
      scroll
      header={header}
      footer={manage ? <AppButton label={t('team.add')} trailing="›" onPress={() => router.push('/(app)/team/invite')} /> : undefined}
    >
      <SectionHeader title={t('team.you')} />
      <ListGroup>
        <ListItem icon="profile" title={user?.name ?? ''} subtitle={t(`team.role_${role}`)} />
      </ListGroup>
      {manage ? (
        <>
          <SectionHeader title={t('team.members')} />
          {members.isLoading ? <SkeletonLoader rows={3} /> : null}
          {members.isError ? <ErrorState onRetry={() => { void members.refetch(); }} /> : null}
          {members.isSuccess && others.length === 0 ? <AppText muted>{t('team.noMembersTitle')}</AppText> : null}
          {others.length > 0 ? (
            <ListGroup>
              {others.map((member) => (
                <ListItem
                  key={member.id}
                  icon={member.role === 'driver' ? 'driver' : 'profile'}
                  title={member.name ?? member.email ?? member.mobile ?? `#${member.id}`}
                  subtitle={`${t(`team.role_${member.role}`)} · ${t(`team.status_${member.status}`)}${member.partner_id ? ` · ${t('masters.partner')}` : ''}`}
                  onPress={member.status === 'suspended' ? undefined : () => open(member)}
                />
              ))}
            </ListGroup>
          ) : null}
        </>
      ) : null}
      <SectionHeader title={t('team.roles')} />
      <ListGroup>
        {ROLES.map((item) => (
          <ListItem key={item} icon={item === 'driver' ? 'driver' : 'profile'} title={t(`team.role_${item}`)} subtitle={t(`team.about_${item}`)} />
        ))}
      </ListGroup>
      <BottomSheet
        visible={chosen !== null}
        title={t('team.manageMember')}
        onClose={() => setChosen(null)}
        footer={
          <>
            {failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure}</AppText> : null}
            <AppButton label={t('team.saveRole')} disabled={nextRole === chosen?.role} loading={change.isPending && change.variables === 'role'} onPress={() => ask('role')} />
            <AppButton label={t(chosen?.status === 'invited' ? 'team.cancelInvite' : 'team.revoke')} variant="dangerSoft" loading={change.isPending && change.variables === 'revoke'} onPress={() => ask('revoke')} />
          </>
        }
      >
        <AppText weight="semibold">{chosen?.name}</AppText>
        <AppText muted>{chosen?.mobile ?? chosen?.email}</AppText>
        {chosen?.partner_id ? (
          <AppButton label={t('access.openPartner')} variant="ghost" onPress={() => { const id = chosen.partner_id; setChosen(null); router.push(`/(app)/partners/${id}` as '/(app)/partners'); }} />
        ) : null}
        {chosen && chosen.role !== 'owner' && chosen.status === 'active' ? (
          <AppLoginCard
            key={chosen.id}
            path={`/memberships/${chosen.id}/pin`}
            state={chosen.login_state ?? (chosen.has_pin ? 'pin' : 'legacy')}
            mobile={chosen.mobile ?? ''}
            onChanged={async () => {
              setChosen(null);
              await client.invalidateQueries({ queryKey: membersKey });
            }}
          />
        ) : null}
        <AppText variant="label">{t('team.role')}</AppText>
        <FilterBar value={nextRole} onChange={(value) => setNextRole(value as Role)} options={ROLES.map((id) => ({ id, label: t(`team.role_${id}`) }))} />
        <AppText muted>{t(`team.about_${nextRole}`)}</AppText>
        {chosen?.role === 'owner' ? <AppText muted>{t('team.ownerOwnPin')}</AppText> : null}
        {needsPin ? <PinInput label={t('account.myPin')} value={myPin} onChangeText={setMyPin} /> : null}
        <ConfirmationDialog
          visible={confirm !== null}
          title={t(confirm === 'revoke' ? 'team.revoke' : 'team.saveRole')}
          body={t(confirm === 'revoke' ? 'team.confirmRevoke' : 'team.confirmRole')}
          rows={[
            { label: t('team.manageMember'), value: chosen?.name ?? '' },
            { label: t('team.role'), value: t(`team.role_${confirm === 'revoke' ? chosen?.role ?? nextRole : nextRole}`) },
          ]}
          confirmLabel={t(confirm === 'revoke' ? 'team.revoke' : 'team.saveRole')}
          tone={confirm === 'revoke' ? 'danger' : 'primary'}
          onCancel={() => setConfirm(null)}
          onConfirm={() => {
            const action = confirm;
            setConfirm(null);
            if (action && !change.isPending) change.mutate(action);
          }}
        />
      </BottomSheet>
    </AppScreen>
  );
}
