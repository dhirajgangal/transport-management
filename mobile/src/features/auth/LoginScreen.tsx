import { useState } from 'react';
import { Platform, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';

import { AppButton } from '@/components/AppButton';
import { AppHeader } from '@/components/AppHeader';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { BrandMark } from '@/components/BrandMark';
import { PasswordInput } from '@/components/PasswordInput';
import type { ClassifiedError } from '@/api/errors';
import { loginSchema, type LoginFormValues } from '@/features/auth/loginSchema';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { useSessionStore } from '@/stores/sessionStore';

export function LoginScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const signIn = useSessionStore((state) => state.signIn);
  const [formError, setFormError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const { control, handleSubmit, formState } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { login: '', password: '' },
  });

  const onSubmit = handleSubmit(async (values) => {
    setSubmitting(true);
    setFormError(null);
    try {
      const deviceUuid = await getOrCreateDeviceUuid(secureStore);
      await signIn(values.login, values.password, deviceUuid, Platform.OS);
      const destination = useSessionStore.getState().destination;
      if (destination === 'companies') {
        router.replace('/companies');
        return;
      }
      if (destination === 'denied') {
        router.replace('/denied');
        return;
      }
      router.replace('/(app)/home');
    } catch (error) {
      const classified = error as ClassifiedError;
      if (classified.kind === 'validation') {
        setFormError(classified.fieldErrors.login?.[0] ?? t('auth.invalid'));
        return;
      }
      if (classified.kind === 'account_inactive') {
        setFormError(t('auth.inactive'));
        return;
      }
      if (classified.kind === 'rate_limited') {
        setFormError(t('auth.rateLimited'));
        return;
      }
      setFormError(classified.message || t('error.body'));
    } finally {
      setSubmitting(false);
    }
  });

  return (
    <AppScreen
      scroll
      footer={
        <View style={{ gap: 12 }}>
          <AppButton label={t('auth.submit')} onPress={() => void onSubmit()} disabled={submitting} />
          <AppText muted style={{ textAlign: 'center' }}>
            {t('footer')}
          </AppText>
        </View>
      }
    >
      <AppHeader title={t('auth.loginTitle')} subtitle={t('auth.loginSubtitle')} />
      <BrandMark />
      <Controller
        control={control}
        name="login"
        render={({ field }) => (
          <AppInput
            label={t('auth.identifier')}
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
            value={field.value}
            onChangeText={field.onChange}
            textContentType="password"
            error={formState.errors.password ? t('validation.required') : undefined}
          />
        )}
      />
      <AppButton
        label={t('auth.forgot')}
        variant="secondary"
        onPress={() => setFormError(t('auth.forgotUnavailable'))}
      />
      {formError ? <AppText>{formError}</AppText> : null}
    </AppScreen>
  );
}
