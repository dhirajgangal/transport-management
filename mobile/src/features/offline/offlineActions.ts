import { canEnterDiesel, canEnterExpenses } from '@/features/operations/contract';

export type OfflineAction = 'newTrip' | 'load' | 'trip' | 'diesel' | 'expense' | 'odometer';

/** What this role may record offline. The server checks again when the entry arrives. */
export function offlineActions(permissions: string[]): OfflineAction[] {
  const manages = permissions.includes('trips.manage');
  return [
    ...(manages ? (['newTrip'] as const) : []),
    ...(manages || permissions.includes('trips.status.update.own') ? (['load'] as const) : []),
    ...(manages || permissions.includes('trips.status.update.own') ? (['trip'] as const) : []),
    ...(canEnterDiesel(permissions) ? (['diesel'] as const) : []),
    ...(canEnterExpenses(permissions) ? (['expense'] as const) : []),
    ...(manages || permissions.includes('diesel.manage') ? (['odometer'] as const) : []),
  ];
}
