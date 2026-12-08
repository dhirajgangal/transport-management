import { useRef, useState } from 'react';
import { Platform } from 'react-native';
import { useTranslation } from 'react-i18next';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';

import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { FormError } from '@/components/FormError';
import { InfoNote } from '@/components/InfoNote';
import { PasswordInput } from '@/components/PasswordInput';
import { loginSchema, type LoginFormValues } from '@/features/auth/loginSchema';
import { useOpenAfterSignIn } from '@/features/auth/usePinSignIn';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/**
 * Only for moving an existing account to a PIN: the server refuses it once that account has signed in
 * with a 6-digit PIN. An owner is asked to set a PIN straight after.
 */
export function PasswordSignInScreen() {
  const { t } = useTranslation();
  const signIn = useSessionStore((state) => state.signIn);
  const open = useOpenAfterSignIn();
  const [formError, setFormError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const inFlight = useRef(false);
  const { control, handleSubmit, formState } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { login: '', password: '' },
  });

  const signInWith = async (values: LoginFormValues) => {
    // The keyboard's submit key must not start a second sign-in.
    if (inFlight.current) return;
    inFlight.current = true;
    setSubmitting(true);
    setFormError(null);
    try {
      await signIn(values.login, values.password, await getOrCreateDeviceUuid(secureStore), Platform.OS);
      open();
    } catch (error) {
      const classified = error as ClassifiedError;
      setFormError(
        classified.code === 'pin_required' ? classified.message
          : classified.kind === 'validation' ? t('auth.invalid')
            : classified.kind === 'account_inactive' ? t('auth.inactive')
              : classified.kind === 'rate_limited' ? t('auth.rateLimited')
                : classified.message || t('error.body'),
      );
    } finally {
      inFlight.current = false;
      setSubmitting(false);
    }
  };
  const submit = () => {
    void handleSubmit(signInWith)();
  };

  return (
    <AppScreen
      scroll
      header={{ title: t('account.oldPasswordTitle'), subtitle: t('account.oldPasswordHint'), fallback: '/login' }}
      footer={<AppButton label={t('auth.submit')} trailing="›" loading={submitting} onPress={submit} />}
    >
      <AppCard style={{ gap: space.lg }}>
        <Controller
          control={control}
          name="login"
          render={({ field }) => (
            <AppInput
              label={t('auth.identifier')}
              fill="soft"
              value={field.value}
              onChangeText={field.onChange}
              autoCapitalize="none"
              autoCorrect={false}
              keyboardType="email-address"
              textContentType="username"
              placeholder={t('auth.identifierPlaceholder')}
              error={formState.errors.login ? t('validation.required') : undefined}
            />
          )}
        />
        <Controller
          control={control}
          name="password"
          render={({ field }) => (
            <PasswordInput
              label={t('auth.password')}
              fill="soft"
              value={field.value}
              onChangeText={field.onChange}
              textContentType="password"
              onSubmitEditing={submit}
              error={formState.errors.password ? t('validation.required') : undefined}
            />
          )}
        />
        <FormError text={formError} />
      </AppCard>
      <InfoNote text={t('account.staffAsk')} />
    </AppScreen>
  );
}
