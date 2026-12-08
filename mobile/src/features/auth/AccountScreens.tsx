import { useEffect, useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { FormError } from '@/components/FormError';
import { InfoNote } from '@/components/InfoNote';
import { PinInput } from '@/components/PinInput';
import { StepFooter, StepProgress, useSteps } from '@/components/Steps';
import { showSuccess } from '@/components/Toast';
import { EmailCodeStep } from '@/features/auth/EmailCodeStep';
import { MobileInput } from '@/features/auth/MobileInput';
import { pinProblem } from '@/features/auth/pin';
import { usePinSignIn } from '@/features/auth/usePinSignIn';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { usePreferenceStore } from '@/stores/preferenceStore';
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
  const errored = (names: string[]) => names.some((name) => errors[name]);
  /** Checks one step; true when it may move on. */
  const check = (found: Errors) => {
    setProblem(null);
    setErrors(found);
    return !Object.values(found).some(Boolean);
  };
  return { values, field, send, check, errored, required, busy, problem };
}

export function RegisterScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const form = useAccountForm({ company_name: '', company_code: '', owner_name: '', owner_email: '', owner_mobile: '', pin: '', pin_confirmation: '' });
  const { values } = form;
  const steps = useSteps(3);
  const pages = [['company_name', 'company_code'], ['owner_name', 'owner_email', 'owner_mobile'], ['pin', 'pin_confirmation']];
  const failedPage = pages.findIndex((names) => form.errored(names));
  const guard = useUnsavedGuard(Object.values(values).some((value) => value !== ''), { signedOut: true });

  const [registered, setRegistered] = useState(false);
  const signIn = usePinSignIn(() => guard.leave(() => router.replace('/(app)/onboarding')));
  const pinRules = (): Errors => ({
    pin: pinProblem(values.pin) ? t('login.pinSix') : undefined,
    pin_confirmation: values.pin_confirmation !== values.pin ? t('login.mismatch') : undefined,
  });
  const submit = () =>
    form.send({ ...form.required('company_name', 'company_code', 'owner_name', 'owner_email', 'owner_mobile'), ...pinRules() }, async () => {
      await api.request({ method: 'POST', path: '/auth/register-company', body: { ...values, locale }, allowDuringIdentityTransition: true });
      showSuccess(t('saas.registered'));
      // The company exists; from here only signing in is left, so registering is not offered again.
      setRegistered(true);
      await signIn.submit(values.owner_mobile, values.pin);
    });

  // A refusal from the server can name a field of an earlier step; show that step.
  const refused = form.problem !== null && failedPage >= 0 && failedPage < steps.step ? failedPage : null;
  const { goTo } = steps;
  useEffect(() => {
    if (refused !== null) goTo(refused);
  }, [refused, goTo]);

  if (registered) {
    return (
      <AppScreen scroll header={{ title: t('account.verifyEmail'), subtitle: t('saas.registerTitle') }}>
        {signIn.emailHint !== null ? (
          <EmailCodeStep hint={signIn.emailHint} busy={signIn.busy} error={signIn.error} onSubmit={(emailCode) => { void signIn.submit(values.owner_mobile, values.pin, { emailCode }); }} />
        ) : (
          <>
            <FormError text={signIn.error} />
            <AppButton label={t('account.backToLogin')} loading={signIn.busy} onPress={() => guard.leave(() => router.replace('/login'))} />
          </>
        )}
        {guard.dialog}
      </AppScreen>
    );
  }

  return (
    <AppScreen art="register" scroll header={{ title: t('saas.registerTitle'), subtitle: t('saas.registerSubtitle') }} footer={<StepFooter steps={steps} submitLabel={t('saas.register')} loading={form.busy} onSubmit={submit} onNext={() => form.check(form.required(...pages[steps.step]))} />}>
      <StepProgress step={steps.step} titles={[t('steps.company'), t('steps.owner'), t('steps.pin')]} />
      <AppCard style={{ gap: space.lg }}>
        {steps.step === 0 ? (
          <>
            <AppInput required label={t('saas.companyName')} {...form.field('company_name')} />
            <AppInput required label={t('saas.companyCode')} helper={t('saas.companyCodeHelp')} autoCapitalize="characters" autoCorrect={false} {...form.field('company_code')} />
          </>
        ) : null}
        {steps.step === 1 ? (
          <>
            <AppInput required label={t('saas.ownerName')} {...form.field('owner_name')} />
            <AppInput required label={t('saas.email')} keyboardType="email-address" textContentType="emailAddress" autoComplete="email" autoCapitalize="none" autoCorrect={false} {...form.field('owner_email')} />
            <MobileInput required label={t('saas.mobile')} {...form.field('owner_mobile')} />
          </>
        ) : null}
        {steps.step === 2 ? (
          <>
            <PinInput required label={t('login.newPin')} {...form.field('pin')} />
            <PinInput required label={t('login.confirmPin')} {...form.field('pin_confirmation')} />
            <InfoNote text={t('account.pinForLogin')} />
          </>
        ) : null}
        <FormError text={form.problem} />
      </AppCard>
      {guard.dialog}
    </AppScreen>
  );
}
