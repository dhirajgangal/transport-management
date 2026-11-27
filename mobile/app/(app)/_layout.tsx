import { Redirect, Tabs } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { BottomTabBar } from '@/components/BottomTabBar';
import { OfflineBanner } from '@/components/OfflineBanner';
import { tabIcon, tabsForRole, type AppTab } from '@/navigation/shell';
import { useSessionStore } from '@/stores/sessionStore';

export default function AppTabs() {
  const { t } = useTranslation();
  const active = useSessionStore((state) => state.active);
  const booting = useSessionStore((state) => state.booting);
  const allowed = new Set(tabsForRole(active?.role ?? ''));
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
        <Tabs.Screen name="drivers" options={{ href: null }} />
        <Tabs.Screen name="diesel" options={{ href: null }} />
        <Tabs.Screen name="expenses" options={{ href: null }} />
        <Tabs.Screen name="parties" options={{ href: null }} />
        <Tabs.Screen name="fuel" options={{ href: null }} />
        <Tabs.Screen name="partners" options={{ href: null }} />
        <Tabs.Screen name="masters" options={{ href: null }} />
        <Tabs.Screen name="profile" options={{ href: null }} />
        <Tabs.Screen name="finance" options={{ href: null }} />
      </Tabs>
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
