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
  return [textOf(record, 'origin_name_snapshot'), textOf(record, 'destination_name_snapshot')].filter(Boolean).join(' → ');
}
