import type { TFunction } from 'i18next';

import type { Bootstrap } from '@/sync/syncStore';
import type { Tone } from '@/components/StatusBadge';
import type { KitIconName } from '@/components/KitIcon';
import type { QueueRow } from '@/sync/outbox';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { formatBusinessDate, formatInr } from '@/utils/money';

const icons: Record<string, KitIconName> = {
  'trip.create': 'route',
  'trip_load.create': 'route',
  'trip.start': 'route',
  'trip.complete': 'route',
  'diesel.create': 'diesel',
  'trip_expense.create': 'expense',
  'odometer.create': 'vehicles',
};

export function payloadOf(row: QueueRow): Record<string, unknown> {
  try {
    return JSON.parse(row.payload_json) as Record<string, unknown>;
  } catch {
    return {};
  }
}

export function entryIcon(row: QueueRow): KitIconName {
  return icons[row.operation_type] ?? 'document';
}

const typeKey = (type: string) => type.replace('.', '_') as 'diesel_create';

export function entryTitle(t: TFunction, row: QueueRow): string {
  return t(`sync.type.${typeKey(row.operation_type)}`);
}

export function entrySummary(t: TFunction, row: QueueRow, trips: Bootstrap['trips'] = []): string {
  const payload = payloadOf(row);
  const text = (key: string) => (typeof payload[key] === 'string' || typeof payload[key] === 'number' ? String(payload[key]) : '');
  return [
    text('amount') ? formatInr(text('amount')) : '',
    text('litres') ? `${t('ops.dieselLitres')}: ${text('litres')}` : '',
    text('reading') ? `${t('ops.odometer')}: ${text('reading')}` : '',
    text('trip_id') ? trips.find((trip) => String(trip.id) === text('trip_id'))?.trip_number || t('sync.tripNumber', { id: text('trip_id') }) : '',
    [text('origin_name_snapshot'), text('destination_name_snapshot')].filter(Boolean).join(' → '),
    text('planned_start_date') ? formatBusinessDate(text('planned_start_date'), usePreferenceStore.getState().locale) : '',
    row.attachments > 0 ? t('sync.withReceipt') : '',
  ].filter(Boolean).join(' · ');
}

export function entryTone(row: QueueRow): Tone {
  return row.state === 'applied' ? 'success' : row.state === 'pending' ? 'warning' : 'error';
}

/** Waiting because the plan does not include it now. It is kept and sent again. */
export const featureHeld = (row: QueueRow): boolean => row.state !== 'applied' && row.last_error_code === 'subscription_feature_denied';

/** Plain-language reason for a refusal; the server's own message is shown under it. */
export function refusalKey(row: QueueRow): 'sync.why.feature' | 'sync.why.permission' | 'sync.why.period' | 'sync.why.changed' | 'sync.why.parent' | 'sync.why.other' {
  const code = row.last_error_code ?? '';
  if (featureHeld(row)) return 'sync.why.feature';
  if (code === 'sync_forbidden') return 'sync.why.permission';
  if (code.includes('period')) return 'sync.why.period';
  if (row.state === 'conflict') return 'sync.why.changed';
  if (row.state === 'blocked_dependency') return 'sync.why.parent';
  return 'sync.why.other';
}
