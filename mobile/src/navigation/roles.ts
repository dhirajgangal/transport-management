import type { Membership } from '@/api/types';

export type AppDestination =
  | 'login'
  | 'expired'
  | 'offline'
  | 'error'
  | 'companies'
  | 'home'
  | 'denied';

export type SessionProbe = 'none' | 'ok' | 'unauthorized' | 'offline' | 'error';

export function decideSession(input: {
  token: string | null;
  probe: SessionProbe;
  memberships: Membership[];
  active: Membership | null;
}): AppDestination {
  if (input.probe === 'unauthorized') {
    return 'expired';
  }
  if (!input.token) {
    return 'login';
  }
  if (input.probe === 'offline') {
    return 'offline';
  }
  if (input.probe !== 'ok') {
    return 'error';
  }
  if (input.active) {
    return isKnownRole(input.active.role) ? 'home' : 'denied';
  }
  if (input.memberships.length === 0) {
    return 'denied';
  }
  if (input.memberships.length === 1) {
    return isKnownRole(input.memberships[0].role) ? 'home' : 'denied';
  }
  return 'companies';
}

export function isKnownRole(role: string): boolean {
  return role === 'owner' || role === 'office_staff' || role === 'driver';
}

export type RoleArea = 'owner' | 'staff' | 'driver';

export function canAccessArea(role: string, area: RoleArea): boolean {
  if (area === 'owner') {
    return role === 'owner';
  }
  if (area === 'staff') {
    return role === 'office_staff';
  }
  return role === 'driver';
}

const DRIVER_HIDDEN = new Set([
  'freight',
  'profit',
  'party_balance',
  'pump_balance',
  'other_vehicles',
  'owner_finance',
]);

export function driverMaySee(topic: string): boolean {
  return !DRIVER_HIDDEN.has(topic);
}

export function homeSegment(role: string): 'owner' | 'staff' | 'driver' | 'denied' {
  if (role === 'owner') {
    return 'owner';
  }
  if (role === 'office_staff') {
    return 'staff';
  }
  if (role === 'driver') {
    return 'driver';
  }
  return 'denied';
}
