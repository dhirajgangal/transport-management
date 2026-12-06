import { useEffect } from 'react';
import { Stack } from 'expo-router';
import { I18nextProvider } from 'react-i18next';
import { QueryClientProvider } from '@tanstack/react-query';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { useFonts } from 'expo-font';
import * as SplashScreen from 'expo-splash-screen';
import { View } from 'react-native';
import * as Network from 'expo-network';
import { getLocales } from 'expo-localization';
import { Inter_400Regular, Inter_600SemiBold, Inter_700Bold } from '@expo-google-fonts/inter';
import { NotoSansGujarati_400Regular, NotoSansGujarati_600SemiBold, NotoSansGujarati_700Bold } from '@expo-google-fonts/noto-sans-gujarati';
import { NotoSansDevanagari_400Regular, NotoSansDevanagari_600SemiBold, NotoSansDevanagari_700Bold } from '@expo-google-fonts/noto-sans-devanagari';

import '@/gps/tracking';
import i18n from '@/i18n';
import { normalizeLocale } from '@/i18n/resources';
import { secureStore } from '@/security/secureStore';
import { appQueryClient } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';
import { ThemeProvider, useTheme } from '@/theme/ThemeProvider';
import { ToastHost } from '@/components/Toast';
import { useScreenAnimation } from '@/components/Motion';
import { openAppDatabase } from '@/database/client';

void SplashScreen.preventAutoHideAsync();

/** The root screens sit on the theme's background, so a change of screen never flashes white. */
function ThemedStack() {
  const { colors } = useTheme();
  const animation = useScreenAnimation('rise');
  return <Stack screenOptions={{ headerShown: false, animation, contentStyle: { backgroundColor: colors.background } }} />;
}

function LaunchBackground() {
  const { colors } = useTheme();
  return <View style={{ flex: 1, backgroundColor: colors.background }} />;
}

export default function RootLayout() {
  const theme = usePreferenceStore((state) => state.theme);
  const locale = usePreferenceStore((state) => state.locale);
  const hydrated = usePreferenceStore((state) => state.hydrated);
  const hydrate = usePreferenceStore((state) => state.hydrate);
  const user = useSessionStore((state) => state.user);
  const [fontsLoaded] = useFonts({
    Inter_400Regular,
    Inter_600SemiBold,
    Inter_700Bold,
    NotoSansGujarati_400Regular,
    NotoSansGujarati_600SemiBold,
    NotoSansGujarati_700Bold,
    NotoSansDevanagari_400Regular,
    NotoSansDevanagari_600SemiBold,
    NotoSansDevanagari_700Bold,
  });

  useEffect(() => {
    void hydrate(secureStore, getLocales()[0]?.languageCode ?? null);
    void openAppDatabase().catch(() => undefined);
  }, [hydrate]);

  useEffect(() => {
    void i18n.changeLanguage(locale);
  }, [locale]);

  // Appearance belongs to this phone: an account never changes it, and only a choice made on the
  // Appearance screen is sent to the account.
  useEffect(() => {
    if (!user) {
      return;
    }
    const nextLocale = normalizeLocale(user.locale);
    if (nextLocale !== usePreferenceStore.getState().locale) {
      void usePreferenceStore.getState().setLocale(secureStore, nextLocale);
    }
  }, [user]);

  useEffect(() => {
    let active = true;
    void Network.getNetworkStateAsync().then((state) => {
      if (active) {
        useConnectivityStore.getState().setOnline(state.isConnected !== false);
      }
    });
    const subscription = Network.addNetworkStateListener((state) => {
      useConnectivityStore.getState().setOnline(state.isConnected !== false);
    });
    return () => {
      active = false;
      subscription.remove();
    };
  }, []);

  useEffect(() => {
    if (fontsLoaded && hydrated) {
      void SplashScreen.hideAsync();
    }
  }, [fontsLoaded, hydrated]);

  if (!fontsLoaded || !hydrated) {
    return (
      <SafeAreaProvider>
        <ThemeProvider preference="system">
          {/* Still behind the native splash: only the matching background, never a second splash. */}
          <LaunchBackground />
        </ThemeProvider>
      </SafeAreaProvider>
    );
  }

  return (
    <I18nextProvider i18n={i18n}>
      <QueryClientProvider client={appQueryClient}>
        <SafeAreaProvider>
          <ThemeProvider preference={theme}>
            <ThemedStack />
            <ToastHost />
          </ThemeProvider>
        </SafeAreaProvider>
      </QueryClientProvider>
    </I18nextProvider>
  );
}
