import type { Tone } from '@/components/StatusBadge';
import { textOf } from '@/features/operations/contract';

export const tripStatusKey = {
  draft: 'ops.draft',
  assigned: 'ops.assigned',
  in_progress: 'ops.inProgress',
  completed: 'ops.completed',
  verified: 'ops.verified',
  cancelled: 'ops.cancelled',
} as const;

export type TripStatusKey = (typeof tripStatusKey)[keyof typeof tripStatusKey];

/** `null` for a status this version does not know, so the caller shows the server's own word. */
export function tripStatusLabelKey(status: string): TripStatusKey | null {
  return Object.prototype.hasOwnProperty.call(tripStatusKey, status)
    ? tripStatusKey[status as keyof typeof tripStatusKey]
    : null;
}

export function tripStatusTone(status: string): Tone {
  if (status === 'completed' || status === 'verified') {
    return 'success';
  }
  if (status === 'in_progress') {
    return 'warning';
  }
  return status === 'cancelled' ? 'error' : 'neutral';
}

const same = (a: string, b: string) => a.trim().toLocaleLowerCase() === b.trim().toLocaleLowerCase();

/**
 * The places of one parent trip in the order its loads were recorded: each load adds its destination, and
 * its origin only when that is not where the previous load ended. Nothing is added or reordered.
 */
export function tripPlaces(record: Record<string, unknown>): string[] {
  const loads = (Array.isArray(record.load_places) ? record.load_places : Array.isArray(record.loads) ? record.loads : []) as Record<string, unknown>[];
  const ordered = [...loads].sort((a, b) => Number(a.sequence ?? 0) - Number(b.sequence ?? 0));
  const chain: string[] = [];
  const add = (place: string) => {
    if (place && (chain.length === 0 || !same(chain[chain.length - 1], place) || chain.length === 1)) chain.push(place);
  };
  for (const load of ordered) {
    add(textOf(load, 'origin_name_snapshot'));
    add(textOf(load, 'destination_name_snapshot'));
  }
  const own = [textOf(record, 'origin_name_snapshot'), textOf(record, 'destination_name_snapshot')].filter(Boolean);
  // One load is the trip's own route; with more than one, the loads are the recorded route.
  if (ordered.length < 2 && own.length > 0) return own;
  return chain.length > 0 ? chain : own;
}

/** Back where it started after at least one stop in between. */
export function isRoundTrip(places: string[]): boolean {
  return places.length >= 3 && same(places[0], places[places.length - 1]);
}

export function tripRoute(record: Record<string, unknown>): string {
  return tripPlaces(record).join(' → ');
}

/** A card-sized route: every place up to six (the heading wraps), otherwise the ends and how many places lie between. */
export function tripRouteSummary(record: Record<string, unknown>): { text: string; between: number; round: boolean } {
  const places = tripPlaces(record);
  const round = isRoundTrip(places);
  if (places.length <= 6) return { text: places.join(' → '), between: Math.max(0, places.length - 2), round };
  return { text: `${places[0]} → … → ${places[places.length - 1]}`, between: places.length - 2, round };
}
