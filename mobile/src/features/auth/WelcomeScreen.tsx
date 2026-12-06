import { View } from 'react-native';
import { Redirect, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import Animated, { FadeInDown, ReduceMotion } from 'react-native-reanimated';

import { Illustration } from '@/components/Illustration';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { Backdrop } from '@/components/Backdrop';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

/** The company owner's choice between signing in and registering a company. Other roles never see it. */
export function WelcomeScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const role = usePreferenceStore((state) => state.role);
  const signedIn = useSessionStore((state) => state.user !== null);

  if (signedIn) return <Redirect href="/" />;
  if (role !== 'owner') return <Redirect href={role ? '/login' : '/role'} />;

  return (
    <AppScreen
      scroll
      padded={false}
      header={{ title: t('team.role_owner'), subtitle: t('start.ownerHint'), onBack: () => router.dismissTo('/role'), icon: 'company' }}
      footer={
        <View style={{ gap: space.sm }}>
          <AppButton label={t('auth.submit')} trailing="›" onPress={() => router.replace('/login')} />
          <AppButton label={t('start.registerCompany')} variant="secondary" onPress={() => router.push('/register')} />
        </View>
      }
    >
      <View style={{ flexGrow: 1, justifyContent: 'center', padding: space.lg, gap: space.md }}>
        <Backdrop />
        <Animated.View entering={FadeInDown.duration(240).reduceMotion(ReduceMotion.System)} style={{ gap: space.md }}>
          <Illustration scene="welcome" size="hero" />
          <AppText variant="title" accessibilityRole="header" style={{ textAlign: 'center' }}>{t('welcome.title')}</AppText>
          <AppText muted style={{ textAlign: 'center' }}>{t('welcome.subtitle')}</AppText>
        </Animated.View>
      </View>
    </AppScreen>
  );
}
