import { useScreenAnimation } from '@/components/Motion';
import { useEffect } from 'react';
import { Redirect, router, Stack } from 'expo-router';
import { View } from 'react-native';

import { onPeriodLocked } from '@/api/periodLock';
import { LoadingState } from '@/components/LoadingState';
import { FeatureGate } from '@/features/subscription/FeatureGate';
import { useSessionStore } from '@/stores/sessionStore';
import { useAutoSync } from '@/sync/useAutoSync';
import { useTheme } from '@/theme/ThemeProvider';

/** A deep link opens with the tabs underneath, so back always has somewhere correct to go. */
export const unstable_settings = { anchor: '(tabs)' };

/**
 * The signed-in stack. The tab screens sit at the bottom; every other screen is pushed above them,
 * without the tab bar, and returns to wherever it was opened from.
 */
export default function SignedInStack() {
  const { colors } = useTheme();
  const active = useSessionStore((state) => state.active);
  const booting = useSessionStore((state) => state.booting);
  const destination = useSessionStore((state) => state.destination);
  const coherent = useSessionStore((state) => state.sessionCoherent);
  const pinSetupRequired = useSessionStore((state) => state.pinSetupRequired);
  useAutoSync();
  useEffect(() => onPeriodLocked(() => router.push('/(app)/period-locked')), []);
  const animation = useScreenAnimation('push');
  // Opened straight on a signed-in screen (a link, a restored page) before the session was read: the
  // screens would see nobody and say "permission not available". The start screen reads it first.
  if (booting) {
    return <Redirect href="/" />;
  }
  if (destination === 'expired') {
    return <Redirect href="/expired" />;
  }
  if (!active) {
    return <Redirect href="/login" />;
  }
  if (pinSetupRequired) {
    return <Redirect href="/pin-setup" />;
  }
  return (
    <>
      <Stack screenOptions={{ headerShown: false, animation, contentStyle: { backgroundColor: colors.background } }} />
      {coherent ? <FeatureGate /> : (
        <View style={{ position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, zIndex: 20, backgroundColor: colors.background }}>
          <LoadingState />
        </View>
      )}
    </>
  );
}
