import { Redirect, Tabs } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';

import { BottomTabBar } from '@/components/BottomTabBar';
import { LoadingState } from '@/components/LoadingState';
import { OfflineBanner } from '@/components/OfflineBanner';
import { reachableTabOptions, screensBeyondTabBar, tabIcon, tabsForRole, type AppTab } from '@/navigation/shell';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export default function AppTabs() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const active = useSessionStore((state) => state.active);
  const booting = useSessionStore((state) => state.booting);
  const destination = useSessionStore((state) => state.destination);
  const coherent = useSessionStore((state) => state.sessionCoherent);
  const allowed = new Set(tabsForRole(active?.role ?? ''));
  if (!booting && destination === 'expired') {
    return <Redirect href="/expired" />;
  }
  if (!booting && !active) {
    return <Redirect href="/login" />;
  }
  return (
    <>
      <OfflineBanner />
      <Tabs
        screenOptions={{ headerShown: false }}
        tabBar={({ state, navigateToTab }) => (
          <BottomTabBar
            active={state.routes[state.index]?.key ?? ''}
            tabs={state.routes
              .filter((route) => allowed.has(route.name as AppTab))
              .map((route) => ({
                id: route.key,
                label: t(labelKey(route.name)),
                icon: tabIcon(route.name as AppTab),
              }))}
            onChange={(id) => navigateToTab(id)}
          />
        )}
      >
        <Tabs.Screen name="home" />
        <Tabs.Screen name="vehicles" />
        <Tabs.Screen name="trips" />
        <Tabs.Screen name="accounts" />
        <Tabs.Screen name="more" />
        {screensBeyondTabBar.map((name) => (
          <Tabs.Screen key={name} name={name} options={reachableTabOptions()} />
        ))}
      </Tabs>
      {coherent ? null : (
        <View style={{ position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, zIndex: 20, backgroundColor: colors.background }}>
          <LoadingState />
        </View>
      )}
    </>
  );
}

function labelKey(name: string): 'nav.home' | 'nav.vehicles' | 'nav.trips' | 'nav.accounts' | 'nav.more' {
  if (name === 'vehicles') {
    return 'nav.vehicles';
  }
  if (name === 'trips') {
    return 'nav.trips';
  }
  if (name === 'accounts') {
    return 'nav.accounts';
  }
  if (name === 'more') {
    return 'nav.more';
  }
  return 'nav.home';
}
