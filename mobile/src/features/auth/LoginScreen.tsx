import { useCallback, useRef, useState, useEffect } from 'react';
import { Keyboard, BackHandler, Platform } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';

import { Illustration } from '@/components/Illustration';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { FormError } from '@/components/FormError';
import { AppScreen } from '@/components/AppScreen';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PasswordInput } from '@/components/PasswordInput';
import type { ClassifiedError } from '@/api/errors';
import { loginSchema, type LoginFormValues } from '@/features/auth/loginSchema';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

export function LoginScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const role = usePreferenceStore((state) => state.role);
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
  // Back from sign-in always means "pick another role", whatever opened this screen.
  const toRole = useCallback(() => router.dismissTo('/role'), [router]);
  useFocusEffect(
    useCallback(() => {
      const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
        toRole();
        return true;
      });
      return () => subscription.remove();
    }, [toRole]),
  );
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
        setFormError(t('auth.invalid'));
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
      center
      header={{ title: role ? t('start.loginTitle', { role: t(`team.role_${role}`) }) : t('auth.loginTitle'), subtitle: t('auth.loginSubtitle'), onBack: toRole }}
      footer={<AppButton label={t('auth.submit')} trailing="›" loading={submitting} onPress={submit} />}
    >
      <Illustration scene={role === 'driver' ? 'loginDriver' : role === 'office_staff' ? 'loginStaff' : 'loginOwner'} size={typing ? 'compact' : 'lead'} />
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
      <ListGroup>
        <ListItem icon="lock" title={t('auth.forgot')} onPress={() => router.push('/forgot-password')} />
      </ListGroup>
    </AppScreen>
  );
}
