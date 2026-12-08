import type { TFunction } from 'i18next';

import type { Bootstrap } from '@/sync/syncStore';
import type { Tone } from '@/components/StatusBadge';
import type { KitIconName } from '@/components/KitIcon';
import { CORRECTED_CODE, type QueueRow } from '@/sync/outbox';
import type { EntryValues } from '@/features/offline/buildEntry';
import type { OfflineAction } from '@/features/offline/offlineActions';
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
export function refusalKey(row: QueueRow): 'sync.why.feature' | 'sync.why.permission' | 'sync.why.period' | 'sync.why.changed' | 'sync.why.parent' | 'sync.why.other'
  | 'sync.why.odometerLow' | 'sync.why.odometerHigh' | 'sync.why.rateMissing' | 'sync.why.check' | 'sync.why.driverLink' | 'sync.why.choice' {
  const code = row.last_error_code ?? '';
  if (featureHeld(row)) return 'sync.why.feature';
  if (code === 'odometer_too_low') return 'sync.why.odometerLow';
  if (code === 'odometer_too_high') return 'sync.why.odometerHigh';
  if (code === 'rate_missing') return 'sync.why.rateMissing';
  if (code === 'driver_not_linked' || code === 'assignment_conflict') return 'sync.why.driverLink';
  if (code === 'choice_missing') return 'sync.why.choice';
  if (row.state === 'rejected' && refusalField(row) !== null) return 'sync.why.check';
  if (code === 'sync_forbidden') return 'sync.why.permission';
  if (code.includes('period')) return 'sync.why.period';
  if (row.state === 'conflict') return 'sync.why.changed';
  if (row.state === 'blocked_dependency') return 'sync.why.parent';
  return 'sync.why.other';
}

/** The field a refusal is about, so the correction form can point at it. */
export function refusalField(row: QueueRow): 'odometer' | 'litres' | 'rate' | 'amount' | 'date' | null {
  const code = row.last_error_code ?? '';
  const message = (row.error_message ?? '').toLowerCase();
  if (code.startsWith('odometer') || message.includes('odometer') || message.includes('reading')) return 'odometer';
  if (code.startsWith('rate') || message.includes('rate')) return 'rate';
  if (message.includes('litre')) return 'litres';
  if (message.includes('amount')) return 'amount';
  if (message.includes('date')) return 'date';
  return null;
}

/** "Corrected" is a pending entry the user fixed after a refusal; the list and detail say so. */
export function stateKey(row: QueueRow): string {
  return row.state === 'pending' && row.last_error_code === CORRECTED_CODE ? 'sync.state.corrected' : `sync.state.${row.state}`;
}

const correctableTypes: Record<string, OfflineAction> = {
  'diesel.create': 'diesel',
  'trip_expense.create': 'expense',
  'odometer.create': 'odometer',
  'trip.create': 'newTrip',
  'trip_load.create': 'load',
};

/** A definitively refused entry the user can correct on the phone. Unclear outcomes are never edited. */
export function correctableAction(row: QueueRow): OfflineAction | null {
  if (row.state !== 'rejected' || row.last_error_code === 'sync_idempotency_payload_conflict') return null;
  return correctableTypes[row.operation_type] ?? null;
}

/** The form values an entry was saved with, to correct it without typing everything again. */
export function valuesFromEntry(row: QueueRow): Partial<EntryValues> {
  const payload = payloadOf(row);
  const text = (key: string) => (typeof payload[key] === 'string' || typeof payload[key] === 'number' ? String(payload[key]) : '');
  const trip = text('trip_id') || (text('trip_client_entity_uuid') ? `uuid:${text('trip_client_entity_uuid')}` : '');
  return {
    tripId: trip,
    vehicleId: text('vehicle_id'),
    driverId: text('driver_id'),
    origin: text('origin_name_snapshot'),
    destination: text('destination_name_snapshot'),
    pumpId: text('fuel_pump_id'),
    categoryId: text('expense_category_id'),
    litres: text('litres'),
    rate: text('rate_per_litre'),
    odometer: text('odometer_reading') || text('reading'),
    amount: text('amount'),
    date: text('filled_on') || text('expense_date') || text('planned_start_date'),
    name: text('expense_name'),
    description: text('expense_description'),
    notes: text('notes'),
    payment: text('payment_mode') || 'cash',
    fullTank: payload.is_full_tank === true,
  };
}
