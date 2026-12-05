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

export function tripRoute(record: Record<string, unknown>): string {
  const own = [textOf(record, 'origin_name_snapshot'), textOf(record, 'destination_name_snapshot')].filter(Boolean);
  if (own.length > 0) return own.join(' → ');
  // No route on the trip itself: where the first load starts and where the last one ends.
  const places = (Array.isArray(record.load_places) ? record.load_places : Array.isArray(record.loads) ? record.loads : []) as Record<string, unknown>[];
  const ordered = [...places].sort((a, b) => Number(a.sequence ?? 0) - Number(b.sequence ?? 0));
  const from = ordered.map((load) => textOf(load, 'origin_name_snapshot')).find(Boolean);
  const to = ordered.map((load) => textOf(load, 'destination_name_snapshot')).filter(Boolean).at(-1);
  return [from, to].filter(Boolean).join(' → ');
}
