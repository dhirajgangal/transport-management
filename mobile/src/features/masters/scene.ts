import { sceneFor, type Scene } from '@/components/Illustration';
import type { KitIconName } from '@/components/KitIcon';

const BY_KIND: Record<string, Scene> = {
  vehicles: 'vehicles', 'vehicle-types': 'vehicles', 'vehicle-groups': 'vehicles', drivers: 'drivers',
  parties: 'partyLedger', 'fuel-pumps': 'pumpLedger', partners: 'partners', 'expense-categories': 'expenses',
  locations: 'tracking', routes: 'trips', materials: 'freight',
};

export function masterScene(kind: string, icon: KitIconName): Scene {
  return BY_KIND[kind] ?? sceneFor(icon);
}
