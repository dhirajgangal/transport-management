import type { TFunction } from 'i18next';

import { formatInr } from '@/utils/money';

export type ActivityRow = {
  id: number;
  action: string;
  at: string | null;
  actor: { id: number; name: string } | null;
  details: { reason?: unknown; role?: unknown; member?: unknown; sessions_revoked?: unknown; changes?: Record<string, [unknown, unknown]> };
};

const MONEY = ['amount', 'rate_per_litre'];
const FIELDS = ['filled_on', 'litres', 'rate_per_litre', 'amount', 'payment_mode', 'odometer_reading', 'notes'];

/** "diesel.created" reads as "Diesel · added". An action without its own words still says what it touched. */
export function activityLines(t: TFunction, row: ActivityRow): { title: string; details: string[] } {
  const dot = row.action.indexOf('.');
  const noun = row.action.slice(0, dot);
  const verb = row.action.slice(dot + 1).replace(/\./g, '_');
  const word = (key: string, fallback: string) => t(key, { defaultValue: t(fallback) });
  const title = `${word(`activity.noun.${noun}`, 'activity.noun.other')} · ${word(`activity.verb.${verb}`, 'activity.verb.other')}`;
  const value = (field: string, raw: unknown) => (raw === null || raw === undefined || raw === '' ? '—' : MONEY.includes(field) ? formatInr(String(raw)) : String(raw));
  const details = Object.entries(row.details.changes ?? {})
    .filter(([field]) => FIELDS.includes(field))
    .map(([field, [from, to]]) => `${t(`activity.field.${field}`)}: ${value(field, from)} → ${value(field, to)}`);
  if (typeof row.details.member === 'string') details.push(`${t('activity.person')}: ${row.details.member}`);
  if (typeof row.details.sessions_revoked === 'number' && row.details.sessions_revoked > 0) details.push(t('activity.signedOut', { count: row.details.sessions_revoked }));
  if (typeof row.details.reason === 'string' && row.details.reason) details.push(`${t('activity.reason')}: ${row.details.reason}`);
  return { title, details };
}
