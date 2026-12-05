import { useRef, useState } from 'react';
import { Platform, View } from 'react-native';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PasswordInput } from '@/components/PasswordInput';
import type { ClassifiedError } from '@/api/errors';
import { loginSchema, type LoginFormValues } from '@/features/auth/loginSchema';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

const truck = require('../../../assets/kit/highway-truck.png') as number;

export function LoginScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const signIn = useSessionStore((state) => state.signIn);
  const [formError, setFormError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const inFlight = useRef(false);
  const { control, handleSubmit, formState } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { login: '', password: '' },
  });

  const signInWith = async (values: LoginFormValues) => {
    // The keyboard's submit key must not start a second sign-in.
    if (inFlight.current) {
      return;
    }
    inFlight.current = true;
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
      // Sign-in is a root screen: there is no signed-out screen to return to.
      header={{ title: t('auth.loginTitle'), subtitle: t('auth.loginSubtitle'), back: false }}
      footer={<AppButton label={t('auth.submit')} trailing="›" loading={submitting} onPress={submit} />}
    >
      <View style={{ borderRadius: radius.hero, overflow: 'hidden', backgroundColor: colors.soft }}>
        <Image source={truck} contentFit="cover" accessible={false} style={{ width: '100%', height: 132 }} />
      </View>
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
        {formError ? (
          <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{formError}</AppText>
        ) : null}
      </AppCard>
      <ListGroup>
        <ListItem icon="lock" title={t('auth.forgot')} onPress={() => router.push('/forgot-password')} />
        <ListItem icon="profile" title={t('saas.createAccount')} subtitle={t('saas.createAccountHint')} onPress={() => router.push('/register')} />
      </ListGroup>
    </AppScreen>
  );
}
