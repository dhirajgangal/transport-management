import { asRecord, stripDriverRestricted } from '@/features/masters/contract';

export const TRIP_STATUSES = ['draft', 'assigned', 'in_progress', 'completed', 'verified', 'cancelled'] as const;

export const MILEAGE_METHODS = ['tank_balance', 'full_tank_to_full_tank', 'purchased_fuel_estimate'] as const;

export type MileageMethod = (typeof MILEAGE_METHODS)[number];

const transitions: Record<string, readonly string[]> = {
  draft: ['assigned', 'cancelled'],
  assigned: ['in_progress', 'cancelled'],
  in_progress: ['completed', 'cancelled'],
  completed: ['verified', 'cancelled'],
  verified: [],
  cancelled: [],
};

const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export function allowedTripTransitions(status: string): string[] {
  return [...(transitions[status] ?? [])];
}

/** Actions the signed-in role may offer. Drivers cannot verify, cancel, or assign. */
export function tripActionsForRole(status: string, role: string): string[] {
  const next = allowedTripTransitions(status);
  if (role === 'driver') {
    return [
      ...(next.includes('in_progress') ? ['start'] : []),
      ...(next.includes('completed') ? ['complete'] : []),
    ];
  }
  return [
    ...(status === 'draft' || status === 'assigned' ? ['assign'] : []),
    ...(next.includes('in_progress') ? ['start'] : []),
    ...(next.includes('completed') ? ['complete'] : []),
    ...(next.includes('verified') ? ['verify'] : []),
    ...(next.includes('cancelled') ? ['cancel'] : []),
  ];
}

export function tripEditable(status: string): boolean {
  return status !== 'verified' && status !== 'cancelled';
}

export function correctionReasonRequired(status: string): boolean {
  return status === 'in_progress' || status === 'completed';
}

/** The create API assigns only when both a vehicle and a driver are present. */
export function tripCreateAssignment(vehicleId: string, driverId: string): 'ok' | 'both' {
  const vehicle = vehicleId.trim() !== '';
  const driver = driverId.trim() !== '';
  return vehicle === driver ? 'ok' : 'both';
}

export function tripListPath(input: { page: number; perPage?: number; status?: string; search?: string; vehicleId?: string }): string {
  const params = new URLSearchParams();
  params.set('page', String(input.page));
  params.set('per_page', String(input.perPage ?? 20));
  if (input.status && input.status !== 'all') {
    params.set('status', input.status);
  }
  const search = input.search?.trim();
  if (search) {
    params.set('search', search);
  }
  if (input.vehicleId) {
    params.set('vehicle_id', input.vehicleId);
  }
  return `/trips?${params.toString()}`;
}

export function clientUuidOrOmit(key: string): string | undefined {
  return uuidPattern.test(key) ? key : undefined;
}

export function mutationRefusedOffline(online: boolean): boolean {
  return !online;
}

export function privateAttachmentCacheNames(names: string[]): string[] {
  return names.filter((name) => name.startsWith('attachment-'));
}

export function orderedLoads<T extends { sequence?: unknown }>(loads: T[]): T[] {
  return [...loads].sort((left, right) => Number(left.sequence ?? 0) - Number(right.sequence ?? 0));
}

/** Parent-trip expenses and diesel are counted once. A load id is traceability only. */
export function sharedCostCountedOnce(row: { counted_once_in_trip_total?: boolean; allocation_scope?: string | null }): boolean {
  return row.counted_once_in_trip_total === true || row.allocation_scope === 'trip' || row.allocation_scope == null;
}

export function compensationQuoteBody(input: {
  driverId: string;
  departure: string;
  returnDate: string;
}): Record<string, string> | null {
  if (input.driverId.trim() === '' || input.departure.trim() === '' || input.returnDate.trim() === '') {
    return null;
  }
  return {
    driver_id: input.driverId.trim(),
    departure_date: input.departure.trim(),
    return_date: input.returnDate.trim(),
  };
}

export function mileageCardsStaySeparate(cards: { method: string }[]): boolean {
  return new Set(cards.map((card) => card.method)).size === cards.length;
}

export function advanceIsCashMovement(kind: string): boolean {
  return kind === 'initial' || kind === 'additional';
}

export function canReadTrips(permissions: string[]): boolean {
  return permissions.includes('trips.read') || permissions.includes('trips.manage') || permissions.includes('trips.read.own');
}

export function canManageTrips(permissions: string[]): boolean {
  return permissions.includes('trips.manage');
}

export function canEnterDiesel(permissions: string[]): boolean {
  return permissions.includes('diesel.manage') || permissions.includes('diesel.manage.own');
}

export function canEnterExpenses(permissions: string[]): boolean {
  return permissions.includes('expenses.manage') || permissions.includes('expenses.manage.own');
}

export function canReadCommercial(permissions: string[]): boolean {
  return permissions.includes('trips.commercial.read');
}

export function canReadProfit(permissions: string[]): boolean {
  return permissions.includes('reports.profit.read');
}

export function textOf(record: Record<string, unknown>, key: string): string {
  const value = record[key];
  if (typeof value === 'string') {
    return value;
  }
  if (typeof value === 'number' || typeof value === 'boolean') {
    return String(value);
  }
  return '';
}

export function stripDriverTree(value: unknown, role: string): unknown {
  if (role !== 'driver') {
    return value;
  }
  if (Array.isArray(value)) {
    return value.map((item) => stripDriverTree(item, role));
  }
  const record = asRecord(value);
  if (!record) {
    return value;
  }
  const stripped = stripDriverRestricted(record, role);
  const next: Record<string, unknown> = {};
  for (const [key, child] of Object.entries(stripped)) {
    next[key] = stripDriverTree(child, role);
  }
  return next;
}
