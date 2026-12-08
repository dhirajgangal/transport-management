import { useState } from 'react';
import { Pressable, Switch, View } from 'react-native';
import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { FactRows } from '@/components/FactRows';
import { FormError } from '@/components/FormError';
import { PinInput } from '@/components/PinInput';
import { showSuccess } from '@/components/Toast';
import { pinPairProblem } from '@/features/auth/pin';
import { masterMutationBlocked } from '@/features/masters/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

/**
 * App login for one driver or staff member. `path` is their `/…/pin` resource and `state` says where
 * the login stands: 'pin' (6-digit PIN), 'legacy' (still signs in the old way), 'disabled' or 'none'.
 * The old PIN is never shown or fetched.
 */
export function AppLoginCard({ path, state, mobile, onChanged }: { path: string; state: string; mobile: string; onChanged: () => unknown }) {
  const { t } = useTranslation();
  const online = useConnectivityStore((store) => store.online);
  const [sheet, setSheet] = useState(false);
  const [disabling, setDisabling] = useState(false);
  const [notice, setNotice] = useState('');
  const hasPin = state === 'pin';
  const enabled = hasPin || state === 'legacy';
  const save = useMutation({
    mutationFn: (pin: string | null) => pin === null
      ? api.request({ method: 'DELETE', path })
      : api.request({ method: 'POST', path, body: { pin, pin_confirmation: pin } }),
    onSuccess: async (_data, pin) => {
      setSheet(false);
      showSuccess(t(pin === null ? 'login.disabled' : hasPin ? 'login.pinChanged' : 'login.enabled'));
      await onChanged();
    },
  });
  const blocked = () => {
    if (!masterMutationBlocked(online)) return false;
    setNotice(t('masters.offline'));
    return true;
  };
  const open = () => {
    if (blocked()) return;
    setNotice('');
    save.reset();
    setSheet(true);
  };
  const disable = <AppButton label={t('login.disable')} variant="dangerSoft" loading={save.isPending && save.variables === null} onPress={() => { if (!blocked()) setDisabling(true); }} />;
  return (
    <AppCard style={{ gap: layout.stackGap }}>
      <AppText variant="label">{t('login.title')}</AppText>
      <FactRows
        facts={[
          { label: t('login.status'), value: t(enabled ? 'login.on' : 'login.off') },
          { label: t('login.mobile'), value: mobile || '—' },
          { label: t('login.pin'), value: t(hasPin ? 'login.pinSet' : 'login.pinNotSet') },
        ]}
      />
      {state === 'legacy' ? <AppText muted>{t('login.legacy')}</AppText> : null}
      <FormError text={notice || (!sheet ? readClassified(save.error)?.message ?? null : null)} />
      {enabled ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space.sm }}>
          <View style={{ flexGrow: 1, flexBasis: 140 }}>
            <AppButton label={t(hasPin ? 'login.changePin' : 'login.setPin')} variant="secondary" onPress={open} />
          </View>
          <View style={{ flexGrow: 1, flexBasis: 140 }}>{disable}</View>
        </View>
      ) : (
        <AppButton label={t('login.enable')} onPress={open} />
      )}
      <PinSheet
        visible={sheet}
        title={t(hasPin ? 'login.changePin' : state === 'legacy' ? 'login.setPin' : 'login.enable')}
        subtitle={t('login.usesNumber', { mobile })}
        pending={save.isPending}
        error={readClassified(save.error)?.message ?? null}
        onClose={() => setSheet(false)}
        onDone={(pin) => { if (!save.isPending) save.mutate(pin); }}
      />
      <ConfirmationDialog
        visible={disabling}
        title={t('login.disable')}
        body={t('login.disableBody')}
        rows={[{ label: t('login.mobile'), value: mobile }]}
        confirmLabel={t('login.disable')}
        tone="danger"
        onCancel={() => setDisabling(false)}
        onConfirm={() => {
          setDisabling(false);
          if (!save.isPending) save.mutate(null);
        }}
      />
    </AppCard>
  );
}

/** The new PIN and the same PIN again, typed on the phone's number keyboard. */
export function PinSheet({ visible, title, subtitle, pending, error, onClose, onDone }: {
  visible: boolean;
  title: string;
  subtitle: string;
  pending: boolean;
  error: string | null;
  onClose: () => void;
  onDone: (pin: string) => void;
}) {
  const { t } = useTranslation();
  const [first, setFirst] = useState('');
  const [second, setSecond] = useState('');
  const [problem, setProblem] = useState('');
  const close = () => {
    setFirst('');
    setSecond('');
    setProblem('');
    onClose();
  };
  const save = () => {
    const found = pinPairProblem(first, second);
    setProblem(found ? t(found) : '');
    if (!found) onDone(first);
  };
  // A closed sheet keeps nothing that was typed.
  if (!visible && (first || second)) {
    setFirst('');
    setSecond('');
  }
  return (
    <BottomSheet visible={visible} title={title} onClose={close} footer={<AppButton label={t('login.savePin')} loading={pending} onPress={save} />}>
      <AppText muted>{subtitle}</AppText>
      <PinInput label={t('login.newPin')} value={first} onChangeText={(next) => { setFirst(next); setProblem(''); }} autoFocus />
      <PinInput label={t('login.confirmPin')} value={second} onChangeText={(next) => { setSecond(next); setProblem(''); }} onSubmitEditing={save} />
      <FormError text={problem || error} />
      <AppText muted>{t('pin.setHint')}</AppText>
    </BottomSheet>
  );
}

/** "Enable app login" on the driver and staff forms: the person's own mobile number, and a PIN typed twice. */
export function AppLoginFields({ on, onToggle, pin, confirm, onPin, onConfirm, mobile, error }: {
  on: boolean;
  /** Left out where the login is not optional (a team member is a login). */
  onToggle?: (next: boolean) => void;
  pin: string;
  confirm: string;
  onPin: (next: string) => void;
  onConfirm: (next: string) => void;
  mobile: string;
  error?: string;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <AppCard style={{ gap: layout.stackGap }}>
      {/* The whole row turns login on or off, not only the small switch. */}
      {onToggle ? <Pressable
        onPress={() => onToggle(!on)}
        accessibilityRole="switch"
        accessibilityLabel={t('login.switch')}
        accessibilityState={{ checked: on }}
        style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: layout.fieldHeight }}
      >
        <View style={{ flex: 1 }}>
          <AppText variant="label">{t('login.switch')}</AppText>
          <AppText variant="caption" muted>{on && mobile ? t('login.usesNumber', { mobile }) : t('login.switchHelp')}</AppText>
        </View>
        <Switch
          accessible={false}
          importantForAccessibility="no-hide-descendants"
          value={on}
          onValueChange={onToggle}
          trackColor={{ true: colors.primary, false: colors.line }}
          thumbColor={colors.onPrimary}
        />
      </Pressable> : (
        <View style={{ gap: space.xs }}>
          <AppText variant="label">{t('login.title')}</AppText>
          {mobile ? <AppText variant="caption" muted>{t('login.usesNumber', { mobile })}</AppText> : null}
        </View>
      )}
      {on ? (
        <>
          <PinInput required label={t('login.newPin')} value={pin} onChangeText={onPin} error={error} />
          <PinInput required label={t('login.confirmPin')} value={confirm} onChangeText={onConfirm} />
        </>
      ) : null}
    </AppCard>
  );
}
