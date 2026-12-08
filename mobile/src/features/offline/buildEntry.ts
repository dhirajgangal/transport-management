import type { OfflineAction } from '@/features/offline/offlineActions';
import type { OfflineEntryType, QueueRow } from '@/sync/outbox';
import { payloadOf } from '@/features/offline/entryPresentation';
import type { Bootstrap } from '@/sync/syncStore';

export type EntryValues = {
  tripId: string;
  vehicleId: string;
  driverId: string;
  origin: string;
  destination: string;
  pumpId: string;
  categoryId: string;
  litres: string;
  /** The rate on the bill; asked only for a pump with no rate on file. */
  rate?: string;
  odometer: string;
  amount: string;
  date: string;
  name: string;
  description: string;
  notes: string;
  payment: string;
  fullTank: boolean;
};

/** `clientUuid` is set for a trip created on this phone that the server has not numbered yet. */
export type TripChoice = { id: number; number?: string | null; vehicle_id: number | null; status: string; dependsOn: string | null; clientUuid?: string };

const settled = (row: QueueRow) => row.state === 'applied' || row.state === 'rejected' || row.state === 'conflict';

/** How a payload names a trip, whether or not the server has seen it. */
export const tripReference = (trip: TripChoice): Record<string, unknown> =>
  trip.clientUuid ? { trip_client_entity_uuid: trip.clientUuid } : { trip_id: trip.id };

/** Trips as they will be once the waiting entries are accepted, and the entry each depends on. */
export function tripsAfterQueue(bootstrap: Bootstrap, queue: QueueRow[]): TripChoice[] {
  const created: TripChoice[] = queue
    .filter((row) => !settled(row) && row.operation_type === 'trip.create' && row.client_entity_uuid)
    .map((row, index) => {
      const payload = payloadOf(row);
      return {
        id: -(index + 1),
        vehicle_id: payload.vehicle_id ? Number(payload.vehicle_id) : null,
        status: payload.vehicle_id && payload.driver_id ? 'assigned' : 'draft',
        dependsOn: row.operation_uuid,
        clientUuid: row.client_entity_uuid as string,
      };
    });
  const known = bootstrap.trips.map((trip) => ({ id: trip.id, number: trip.trip_number, vehicle_id: trip.vehicle_id, status: trip.status, dependsOn: null as string | null }));
  return [...known, ...created].map((trip: TripChoice) => {
    let { status, dependsOn } = trip;
    for (const row of queue) {
      if (settled(row) || (row.operation_type !== 'trip.start' && row.operation_type !== 'trip.complete')) continue;
      const payload = payloadOf(row);
      if (trip.clientUuid ? payload.trip_client_entity_uuid !== trip.clientUuid : Number(payload.trip_id) !== trip.id) continue;
      status = row.operation_type === 'trip.start' ? 'in_progress' : 'completed';
      dependsOn = row.operation_uuid;
    }
    return { ...trip, status, dependsOn };
  });
}

const decimal = /^\d+(\.\d{1,3})?$/;
const money = /^\d+(\.\d{1,2})?$/;

export type Built = {
  type: OfflineEntryType;
  payload: Record<string, unknown>;
  dependsOn: string | null;
} | { problem: 'validation.required' | 'sync.invalidNumber' };

export function buildEntry(action: OfflineAction, values: EntryValues, trips: TripChoice[], now: Date): Built {
  const v = (key: keyof EntryValues) => String(values[key]).trim();
  const trip = trips.find((item) => String(item.id) === v('tripId'));
  const dependsOn = trip?.dependsOn ?? null;
  const optional = (target: Record<string, unknown>, key: string, value: string) => {
    if (value) target[key] = value;
  };
  if (action === 'newTrip') {
    if (!v('date')) return { problem: 'validation.required' };
    // A vehicle and a driver are assigned together, or not at all.
    if (!v('vehicleId') !== !v('driverId')) return { problem: 'validation.required' };
    const payload: Record<string, unknown> = { planned_start_date: v('date') };
    if (v('vehicleId')) Object.assign(payload, { vehicle_id: Number(v('vehicleId')), driver_id: Number(v('driverId')) });
    optional(payload, 'notes', v('notes'));
    return { type: 'trip.create', payload, dependsOn: null };
  }
  if (action === 'load') {
    if (!trip || !v('origin') || !v('destination')) return { problem: 'validation.required' };
    const payload: Record<string, unknown> = { ...tripReference(trip), origin_name_snapshot: v('origin'), destination_name_snapshot: v('destination') };
    optional(payload, 'notes', v('notes'));
    return { type: 'trip_load.create', payload, dependsOn };
  }
  if (action === 'trip') {
    if (!trip || (trip.status !== 'assigned' && trip.status !== 'in_progress')) return { problem: 'validation.required' };
    if (v('odometer') && !decimal.test(v('odometer'))) return { problem: 'sync.invalidNumber' };
    const starting = trip.status === 'assigned';
    // The server refuses a completion without it.
    if (!starting && !v('odometer')) return { problem: 'validation.required' };
    const payload: Record<string, unknown> = tripReference(trip);
    optional(payload, starting ? 'odometer_start' : 'odometer_end', v('odometer'));
    return { type: starting ? 'trip.start' : 'trip.complete', payload, dependsOn };
  }
  if (action === 'diesel') {
    if (!v('vehicleId') || !v('pumpId') || !v('litres') || !v('odometer')) return { problem: 'validation.required' };
    if (!decimal.test(v('litres')) || Number(v('litres')) <= 0 || !decimal.test(v('odometer'))) return { problem: 'sync.invalidNumber' };
    const payload: Record<string, unknown> = {
      vehicle_id: Number(v('vehicleId')),
      fuel_pump_id: Number(v('pumpId')),
      litres: v('litres'),
      odometer_reading: v('odometer'),
      payment_mode: values.payment,
      is_full_tank: values.fullTank,
      // When it was filled, not when the connection came back.
      filled_at: now.toISOString(),
      filled_on: v('date'),
    };
    if (values.rate !== undefined && values.rate.trim() !== '') {
      if (!money.test(values.rate.trim()) || Number(values.rate) <= 0) return { problem: 'sync.invalidNumber' };
      payload.rate_per_litre = values.rate.trim();
    }
    if (trip) Object.assign(payload, tripReference(trip));
    optional(payload, 'notes', v('notes'));
    return { type: 'diesel.create', payload, dependsOn };
  }
  if (action === 'expense') {
    if (!trip || !v('categoryId') || !v('amount') || !v('date')) return { problem: 'validation.required' };
    if (!money.test(v('amount')) || Number(v('amount')) <= 0) return { problem: 'sync.invalidNumber' };
    const payload: Record<string, unknown> = {
      ...tripReference(trip),
      expense_category_id: Number(v('categoryId')),
      amount: v('amount'),
      expense_date: v('date'),
    };
    optional(payload, 'expense_name', v('name'));
    optional(payload, 'expense_description', v('description'));
    optional(payload, 'notes', v('notes'));
    return { type: 'trip_expense.create', payload, dependsOn };
  }
  if (!v('vehicleId') || !v('odometer')) return { problem: 'validation.required' };
  if (!decimal.test(v('odometer'))) return { problem: 'sync.invalidNumber' };
  return { type: 'odometer.create', payload: { vehicle_id: Number(v('vehicleId')), reading: v('odometer'), recorded_at: now.toISOString() }, dependsOn: null };
}
