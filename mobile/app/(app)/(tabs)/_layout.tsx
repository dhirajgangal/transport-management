import { useUnreadNotices } from '@/features/support/useUnreadNotices';
import { Tabs } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { BottomTabBar } from '@/components/BottomTabBar';
import { tabIcon, tabLabelKey, tabsForRole, type AppTab } from '@/navigation/shell';
import { useSessionStore } from '@/stores/sessionStore';

/** Root destinations only. Hiding a tab is not the security boundary: each screen checks permission. */
export default function RootTabs() {
  const { t } = useTranslation();
  const role = useSessionStore((state) => state.active?.role ?? '');
  const permissions = useSessionStore((state) => state.active?.permissions);
  const allowed = new Set(tabsForRole(role, permissions));
  const unread = useUnreadNotices();
  return (
    <Tabs
      screenOptions={{ headerShown: false }}
      tabBar={({ state, navigateToTab }) => (
        <BottomTabBar
          active={state.routes[state.index]?.key ?? ''}
          tabs={state.routes
            .filter((route) => allowed.has(route.name as AppTab))
            .map((route) => ({
              id: route.key,
              label: t(tabLabelKey(route.name as AppTab, role)),
              icon: tabIcon(route.name as AppTab, role),
              // Notices are listed under More; a driver has none, so their count stays zero.
              badge: route.name === 'more' ? unread : 0,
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
    </Tabs>
  );
}
