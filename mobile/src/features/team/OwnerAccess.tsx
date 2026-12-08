import { useState } from 'react';
import { Pressable, Switch, View } from 'react-native';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { FactRows } from '@/components/FactRows';
import { FormError } from '@/components/FormError';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { pinProblem } from '@/features/auth/pin';
import { masterMutationBlocked } from '@/features/masters/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

/** What an owner is told about a partner's login. Others get nothing from the server. */
export type OwnerAccess = { state: 'none' | 'off' | 'invited' | 'blocked' | 'setup_pending' | 'active'; membership_id: number | null; is_self: boolean };

export function ownerAccessOf(record: Record<string, unknown> | undefined | null): OwnerAccess | null {
  const value = record?.owner_access;
  return value && typeof value === 'object' && 'state' in value ? (value as OwnerAccess) : null;
}

export const hasOwnerLogin = (access: OwnerAccess | null) => access !== null && access.state !== 'none' && access.state !== 'off';

/** The words shown after owner access was saved. */
export const ownerSavedKey = (emailed: unknown) => (emailed === true ? 'team.partnerEmailed' : emailed === false ? 'team.partnerNoEmail' : 'access.enabled');

/**
 * Owner login on the partner's own page: the same membership Team & access shows. Turning it off is
 * the team's own removal, so the last-owner rule and the PIN check are the same.
 */
export function OwnerAccessCard({ partnerId, access, onChanged }: {
  partnerId: number;
  access: OwnerAccess;
  onChanged: () => unknown;
}) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const online = useConnectivityStore((store) => store.online);
  const hasPin = useSessionStore((state) => state.hasPin);
  const [sheet, setSheet] = useState<'enable' | 'remove' | null>(null);
  const [myPin, setMyPin] = useState('');
  const [notice, setNotice] = useState('');
  const on = hasOwnerLogin(access);
  const save = useMutation({
    mutationFn: (action: 'enable' | 'remove') => {
      const proof = hasPin ? { current_pin: myPin } : {};
      return action === 'enable'
        ? api.request<{ setup_email_sent?: boolean }>({ method: 'POST', path: `/partners/${partnerId}/owner-access`, body: proof })
        : api.request<{ setup_email_sent?: boolean }>({ method: 'DELETE', path: `/memberships/${access.membership_id}`, ...(hasPin ? { body: proof } : {}) });
    },
    onSuccess: async (response, action) => {
      setSheet(null);
      showSuccess(t(action === 'remove' ? 'team.revoked' : ownerSavedKey(response.data.setup_email_sent)));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team') });
      await onChanged();
    },
  });
  const open = (next: 'enable' | 'remove') => () => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    setNotice('');
    setMyPin('');
    save.reset();
    setSheet(next);
  };
  const confirm = () => {
    const problem = hasPin ? pinProblem(myPin) : null;
    setNotice(problem ? t(problem) : '');
    if (!problem && sheet && !save.isPending) save.mutate(sheet);
  };
  const title = t(sheet === 'remove' ? 'access.remove' : access.state === 'setup_pending' ? 'access.resend' : 'access.enable');
  return (
    <AppCard style={{ gap: layout.stackGap }}>
      <AppText variant="label">{t('access.title')}</AppText>
      {/* The number and email are in the record just above; they are not repeated here. */}
      <FactRows facts={[{ label: t('login.status'), value: t(`access.state_${access.state}`) }]} />
      <AppText muted>{t(on ? 'access.identity' : 'access.help')}</AppText>
      <FormError text={sheet ? null : notice} />
      {!on ? <AppButton label={t('access.enable')} onPress={open('enable')} /> : null}
      <View style={{ gap: space.sm }}>
        {access.state === 'setup_pending' ? <AppButton label={t('access.resend')} variant="secondary" onPress={open('enable')} /> : null}
        {on && !access.is_self ? <AppButton label={t('access.remove')} variant="dangerSoft" onPress={open('remove')} /> : null}
      </View>
      <BottomSheet
        visible={sheet !== null}
        title={title}
        onClose={() => setSheet(null)}
        footer={<AppButton label={title} variant={sheet === 'remove' ? 'dangerSoft' : undefined} loading={save.isPending} onPress={confirm} />}
      >
        <AppText muted>{t(sheet === 'remove' ? 'team.confirmRevoke' : 'access.help')}</AppText>
        {hasPin ? <PinInput label={t('account.myPin')} value={myPin} onChangeText={setMyPin} onSubmitEditing={confirm} /> : null}
        <FormError text={notice || (readClassified(save.error)?.message ?? null)} />
      </BottomSheet>
    </AppCard>
  );
}

/** "Enable owner login" on the partner form: the partner's own number and email are used. */
export function OwnerAccessFields({ on, onToggle, pin, onPin, askPin, error }: {
  on: boolean;
  onToggle: (next: boolean) => void;
  pin: string;
  onPin: (next: string) => void;
  askPin: boolean;
  error?: string;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <AppCard style={{ gap: layout.stackGap }}>
      <Pressable
        onPress={() => onToggle(!on)}
        accessibilityRole="switch"
        accessibilityLabel={t('access.enable')}
        accessibilityState={{ checked: on }}
        style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: layout.fieldHeight }}
      >
        <View style={{ flex: 1 }}>
          <AppText variant="label">{t('access.enable')}</AppText>
          <AppText variant="caption" muted>{t('access.help')}</AppText>
        </View>
        <Switch
          accessible={false}
          importantForAccessibility="no-hide-descendants"
          value={on}
          onValueChange={onToggle}
          trackColor={{ true: colors.primary, false: colors.line }}
          thumbColor={colors.onPrimary}
        />
      </Pressable>
      {on && askPin ? <PinInput required label={t('account.myPin')} value={pin} onChangeText={onPin} error={error} /> : null}
    </AppCard>
  );
}
