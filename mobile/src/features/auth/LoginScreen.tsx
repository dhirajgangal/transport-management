import { useEffect, useRef, useState } from 'react';
import { Keyboard } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import type { AppInputHandle } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { FormError } from '@/components/FormError';
import { Illustration } from '@/components/Illustration';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PinInput } from '@/components/PinInput';
import { EmailCodeStep } from '@/features/auth/EmailCodeStep';
import { MobileInput } from '@/features/auth/MobileInput';
import { mobileOk, pinProblem } from '@/features/auth/pin';
import { MOBILE_KEY, useOpenAfterSignIn, usePinSignIn } from '@/features/auth/usePinSignIn';
import { secureStore } from '@/security/secureStore';
import { space } from '@/theme/tokens';

/** The one sign-in for everyone: mobile number and 6-digit PIN. The server decides the role. */
export function LoginScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const open = useOpenAfterSignIn();
  const { companies, emailHint, error, busy, submit, reset, setError } = usePinSignIn(open);
  const [mobile, setMobile] = useState('');
  const [pin, setPin] = useState('');
  const [wrong, setWrong] = useState<{ mobile?: string; pin?: string }>({});
  const pinRef = useRef<AppInputHandle>(null);
  // The drawing steps back while the keyboard is up, so both fields stay in view.
  const [typing, setTyping] = useState(false);
  useEffect(() => {
    const shown = Keyboard.addListener('keyboardDidShow', () => setTyping(true));
    const hidden = Keyboard.addListener('keyboardDidHide', () => setTyping(false));
    return () => {
      shown.remove();
      hidden.remove();
    };
  }, []);
  useEffect(() => {
    let live = true;
    void secureStore.get(MOBILE_KEY).then((saved) => {
      if (live && saved) setMobile((current) => current || saved);
    }).catch(() => undefined);
    return () => { live = false; };
  }, []);

  const login = () => {
    const found = {
      mobile: mobileOk(mobile) ? undefined : t('validation.mobile'),
      pin: pinProblem(pin) ? t('login.pinSix') : undefined,
    };
    setWrong(found);
    if (found.mobile || found.pin) return;
    setError(null);
    void submit(mobile, pin);
  };

  const step = emailHint !== null ? 'code' : companies ? 'company' : 'sign-in';

  return (
    <AppScreen
      scroll
      center
      header={{ title: t('auth.loginTitle'), subtitle: t('pin.subtitle'), back: false }}
      footer={step === 'sign-in' ? <AppButton label={t('auth.submit')} trailing="›" loading={busy} onPress={login} /> : undefined}
    >
      {step === 'code' ? (
        <EmailCodeStep hint={emailHint ?? ''} busy={busy} error={error} onBack={reset} onSubmit={(emailCode) => { void submit(mobile, pin, { emailCode }); }} />
      ) : step === 'company' ? (
        <>
          <AppText variant="title" accessibilityRole="header">{t('pin.chooseCompany')}</AppText>
          <ListGroup>
            {(companies ?? []).map((company) => (
              <ListItem
                key={company.id}
                icon="company"
                title={company.name ?? `#${company.id}`}
                subtitle={t(`team.role_${company.role}` as 'team.role_driver')}
                onPress={() => { void submit(mobile, pin, { companyId: company.id }); }}
              />
            ))}
          </ListGroup>
          <FormError text={error} />
          <AppButton label={t('common.back')} variant="ghost" onPress={reset} />
        </>
      ) : (
        <>
          <Illustration scene="loginOwner" size={typing ? 'compact' : 'lead'} />
          <AppCard style={{ gap: space.lg }}>
            <MobileInput
              fill="soft"
              value={mobile}
              onChangeText={(next) => { setMobile(next); setWrong((current) => ({ ...current, mobile: undefined })); }}
              returnKeyType="next"
              onSubmitEditing={() => pinRef.current?.focus()}
              error={wrong.mobile}
            />
            <PinInput
              ref={pinRef}
              label={t('pin.six')}
              fill="soft"
              value={pin}
              onChangeText={(next) => { setPin(next); setWrong((current) => ({ ...current, pin: undefined })); }}
              onSubmitEditing={login}
              error={wrong.pin}
            />
            <FormError text={error} />
          </AppCard>
          <ListGroup>
            <ListItem icon="lock" title={t('pin.forgotLink')} onPress={() => router.push('/forgot-pin')} />
            <ListItem icon="company" title={t('start.registerCompany')} onPress={() => router.push('/register')} />
            <ListItem icon="language" title={t('start.changeLanguage')} onPress={() => router.push('/language')} />
          </ListGroup>
          {/* Apart from the sign-in above: only for an account that has not set its PIN yet. */}
          <ListGroup>
            <ListItem icon="shield" title={t('account.oldPassword')} subtitle={t('account.oldPasswordHint')} onPress={() => router.push('/password-sign-in')} />
          </ListGroup>
        </>
      )}
    </AppScreen>
  );
}
