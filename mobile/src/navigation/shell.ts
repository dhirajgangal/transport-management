import type { KitIconName } from '@/components/KitIcon';

export type AppTab = 'home' | 'vehicles' | 'trips' | 'accounts' | 'more';

/** Authenticated screens that are not tab-bar items. They must stay declared without `href: null`. */
export const screensBeyondTabBar = [
  'drivers',
  'diesel',
  'expenses',
  'parties',
  'fuel',
  'partners',
  'masters',
  'profile',
  'finance',
] as const;

/** Expo Router redirects a tab with `href: null` back to Home. These screens stay reachable. */
export function reachableTabOptions(): Record<string, never> {
  return {};
}

export type ModuleId = 'vehicles' | 'drivers' | 'trips' | 'diesel' | 'expenses' | 'parties' | 'fuel';

export type ModuleLink = {
  id: ModuleId;
  icon: KitIconName;
  href: '/(app)/vehicles' | '/(app)/drivers' | '/(app)/trips' | '/(app)/diesel' | '/(app)/expenses' | '/(app)/parties' | '/(app)/fuel';
};

export const ownerModules: ModuleLink[] = [
  { id: 'vehicles', icon: 'vehicles', href: '/(app)/vehicles' },
  { id: 'drivers', icon: 'driver', href: '/(app)/drivers' },
  { id: 'trips', icon: 'trip', href: '/(app)/trips' },
  { id: 'diesel', icon: 'diesel', href: '/(app)/diesel' },
  { id: 'expenses', icon: 'expense', href: '/(app)/expenses' },
  { id: 'parties', icon: 'party-ledger', href: '/(app)/parties' },
  { id: 'fuel', icon: 'fuel-pump', href: '/(app)/fuel' },
];

const driverModuleIds = new Set<ModuleId>(['trips', 'diesel', 'expenses']);

export function modulesForRole(role: string): ModuleLink[] {
  if (role === 'driver') {
    return ownerModules.filter((item) => driverModuleIds.has(item.id));
  }
  if (role === 'owner' || role === 'office_staff') {
    return ownerModules;
  }
  return [];
}

export function tabsForRole(role: string): AppTab[] {
  if (role === 'owner') {
    return ['home', 'vehicles', 'trips', 'accounts', 'more'];
  }
  if (role === 'office_staff') {
    return ['home', 'vehicles', 'trips', 'accounts', 'more'];
  }
  if (role === 'driver') {
    return ['home', 'trips', 'more'];
  }
  return ['more'];
}

export function tabIcon(tab: AppTab): KitIconName {
  if (tab === 'home') {
    return 'home';
  }
  if (tab === 'vehicles') {
    return 'vehicles';
  }
  if (tab === 'trips') {
    return 'trip';
  }
  if (tab === 'accounts') {
    return 'reports';
  }
  return 'settings';
}
