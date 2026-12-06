import { useRef, useState } from 'react';
import { Platform } from 'react-native';
import { Redirect, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { FormError } from '@/components/FormError';
import { AppScreen } from '@/components/AppScreen';
import { Illustration } from '@/components/Illustration';
import { InfoNote } from '@/components/InfoNote';
import { PasswordInput } from '@/components/PasswordInput';
import { showSuccess } from '@/components/Toast';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

type Values = Record<string, string>;
type Errors = Record<string, string | undefined>;

/** One signed-out form: it keeps the typed values, sends once, and places server errors on their fields. */
function useAccountForm(initial: Values) {
  const { t } = useTranslation();
  const [values, setValues] = useState(initial);
  const [errors, setErrors] = useState<Errors>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const inFlight = useRef(false);
  const field = (name: string) => ({
    value: values[name],
    error: errors[name],
    onChangeText: (text: string) => {
      setValues((current) => ({ ...current, [name]: text }));
      setErrors((current) => ({ ...current, [name]: undefined }));
    },
  });
  const send = (check: Errors, work: () => Promise<void>) => {
    if (inFlight.current) return;
    setProblem(null);
    setErrors(check);
    if (Object.values(check).some(Boolean)) return;
    inFlight.current = true;
    setBusy(true);
    void work()
      .catch((error: ClassifiedError) => {
        const fields = Object.fromEntries(Object.entries(error.fieldErrors ?? {}).map(([key, list]) => [key, list[0]]));
        setErrors(fields);
        setProblem(error.kind === 'rate_limited' ? t('auth.rateLimited') : Object.keys(fields).length ? t('saas.fixFields') : error.message || t('error.body'));
      })
      .finally(() => {
        inFlight.current = false;
        setBusy(false);
      });
  };
  const required = (...names: string[]): Errors =>
    Object.fromEntries(names.map((name) => [name, values[name].trim() === '' ? t('validation.required') : undefined]));
  const passwordRules = (): Errors => ({
    password: values.password.length < 8 ? t('saas.passwordShort') : undefined,
    password_confirmation: values.password_confirmation !== values.password ? t('saas.passwordMismatch') : undefined,
  });
  return { values, field, send, required, passwordRules, busy, problem };
}

export function RegisterScreen() {
  const { t } = useTranslation();
  const role = usePreferenceStore((state) => state.role);
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const signIn = useSessionStore((state) => state.signIn);
  const form = useAccountForm({ company_name: '', company_code: '', owner_name: '', owner_email: '', owner_mobile: '', password: '', password_confirmation: '' });
  const { values } = form;

  const submit = () =>
    form.send({ ...form.required('company_name', 'company_code', 'owner_name', 'owner_email', 'owner_mobile'), ...form.passwordRules() }, async () => {
      await api.request({ method: 'POST', path: '/auth/register-company', body: { ...values, locale }, allowDuringIdentityTransition: true });
      showSuccess(t('saas.registered'));
      try {
        await signIn(values.owner_email.trim(), values.password, await getOrCreateDeviceUuid(secureStore), Platform.OS);
      } catch {
        // The company exists. Signing in is the only thing left, so do not offer to register again.
        router.replace('/login');
        return;
      }
      router.replace('/(app)/onboarding');
    });

  // Drivers and office staff join a company; they are never offered one to register.
  if (role === 'driver' || role === 'office_staff') return <Redirect href="/login" />;

  return (
    <AppScreen art="register" scroll header={{ title: t('saas.registerTitle'), subtitle: t('saas.registerSubtitle') }} footer={<AppButton label={t('saas.register')} loading={form.busy} onPress={submit} />}>
      <AppCard style={{ gap: space.lg }}>
        <AppInput required label={t('saas.companyName')} {...form.field('company_name')} />
        <AppInput required label={t('saas.companyCode')} helper={t('saas.companyCodeHelp')} autoCapitalize="characters" autoCorrect={false} {...form.field('company_code')} />
        <AppInput required label={t('saas.ownerName')} {...form.field('owner_name')} />
        <AppInput required label={t('saas.email')} keyboardType="email-address" textContentType="emailAddress" autoComplete="email" autoCapitalize="none" autoCorrect={false} {...form.field('owner_email')} />
        <AppInput required label={t('saas.mobile')} keyboardType="phone-pad" textContentType="telephoneNumber" autoComplete="tel" {...form.field('owner_mobile')} />
        <PasswordInput required label={t('auth.password')} {...form.field('password')} />
        <PasswordInput required label={t('saas.passwordAgain')} {...form.field('password_confirmation')} />
        <FormError text={form.problem} />
      </AppCard>
    </AppScreen>
  );
}

export function ForgotPasswordScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const form = useAccountForm({ login: '' });
  const [sent, setSent] = useState(false);
  const submit = () =>
    form.send(form.required('login'), async () => {
      await api.request({ method: 'POST', path: '/auth/password/forgot', body: { login: form.values.login.trim() }, allowDuringIdentityTransition: true });
      setSent(true);
    });
  return (
    <AppScreen art="forgot" scroll header={{ title: t('saas.forgotTitle') }} footer={<AppButton label={t('saas.forgotSend')} loading={form.busy} onPress={submit} />}>
      <AppCard style={{ gap: space.lg }}>
        <AppInput required label={t('auth.identifier')} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} {...form.field('login')} />
        <FormError text={form.problem} />
      </AppCard>
      {sent ? <Illustration scene="success" size="compact" /> : null}
      {sent ? <InfoNote text={t('saas.forgotRecorded')} /> : null}
      <InfoNote text={t('saas.deliveryBlocked')} />
      <AppButton label={t('saas.haveCode')} variant="secondary" onPress={() => router.push({ pathname: '/reset-password', params: { login: form.values.login.trim() } })} />
    </AppScreen>
  );
}

export function ResetPasswordScreen({ login = '' }: { login?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const form = useAccountForm({ login, token: '', password: '', password_confirmation: '' });
  const submit = () =>
    form.send({ ...form.required('login', 'token'), ...form.passwordRules() }, async () => {
      await api.request({ method: 'POST', path: '/auth/password/reset', body: form.values, allowDuringIdentityTransition: true });
      showSuccess(t('saas.resetDone'));
      router.dismissTo('/login');
    });
  return (
    <AppScreen art="reset" scroll header={{ title: t('saas.resetTitle') }} footer={<AppButton label={t('saas.resetSave')} loading={form.busy} onPress={submit} />}>
      <AppCard style={{ gap: space.lg }}>
        <AppInput required label={t('auth.identifier')} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} {...form.field('login')} />
        <AppInput required label={t('saas.code')} autoCapitalize="none" autoCorrect={false} {...form.field('token')} />
        <PasswordInput required label={t('saas.newPassword')} {...form.field('password')} />
        <PasswordInput required label={t('saas.passwordAgain')} {...form.field('password_confirmation')} />
        <FormError text={form.problem} />
      </AppCard>
    </AppScreen>
  );
}
