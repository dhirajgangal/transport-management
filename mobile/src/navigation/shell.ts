import type { KitIconName } from '@/components/KitIcon';
import { canManagePartyLedger } from '@/features/accounting/contract';
import { canEnterDiesel, canEnterExpenses, canManageTrips } from '@/features/operations/contract';

export type AppTab = 'home' | 'vehicles' | 'trips' | 'accounts' | 'more';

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
  { id: 'fuel', icon: 'pump-ledger', href: '/(app)/fuel' },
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

export function tabIcon(tab: AppTab, role = ''): KitIconName {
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
    return 'wallet';
  }
  return role === 'driver' ? 'profile' : 'dashboard';
}

/** A driver's last tab holds only their own profile and settings, so it is named for that. */
export function tabLabelKey(tab: AppTab, role: string): 'nav.home' | 'nav.vehicles' | 'nav.trips' | 'nav.accounts' | 'nav.more' | 'nav.profile' {
  if (tab === 'more') {
    return role === 'driver' ? 'nav.profile' : 'nav.more';
  }
  return `nav.${tab}`;
}

export type QuickAction = {
  id: 'trip' | 'diesel' | 'expense' | 'receipt';
  href: '/(app)/trips/new' | '/(app)/diesel/new' | '/(app)/expenses/new' | '/(app)/accounts/entry?kind=receipt';
};

/** The four entry shortcuts of the reference, each shown only with the permission its form requires. */
export function quickActionsFor(permissions: string[]): QuickAction[] {
  const actions: (QuickAction & { allowed: boolean })[] = [
    { id: 'trip', href: '/(app)/trips/new', allowed: canManageTrips(permissions) },
    { id: 'diesel', href: '/(app)/diesel/new', allowed: canEnterDiesel(permissions) },
    { id: 'expense', href: '/(app)/expenses/new', allowed: canEnterExpenses(permissions) },
    { id: 'receipt', href: '/(app)/accounts/entry?kind=receipt', allowed: canManagePartyLedger(permissions) },
  ];
  return actions.filter((action) => action.allowed).map(({ id, href }) => ({ id, href }));
}
