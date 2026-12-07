import type { TFunction } from 'i18next'
import { formatKolkata } from '@/lib/datetime'

/**
 * What the stored end date means for this kind of access. A company without a subscription has no
 * date, and "renews" is used only when the server says a renewal is available.
 */
export function accessDate(
  t: TFunction,
  language: string,
  row: { access_type?: string | null; period_end?: string | null; trial_ends_at?: string | null; renews?: boolean | null },
  now = Date.now(),
): string | null {
  if (!row.access_type || row.access_type === 'none') return null
  if (row.access_type === 'lifetime') return t('freeAccess.never')
  const value = row.access_type === 'trial' ? row.trial_ends_at ?? row.period_end : row.period_end ?? row.trial_ends_at
  const date = formatKolkata(value, language)
  if (!value || !date) return null
  const past = new Date(value).getTime() < now
  const key = row.renews && !past ? 'renews'
    : row.access_type === 'trial' ? (past ? 'trialEnded' : 'trialEnds')
    : row.access_type === 'complimentary' ? (past ? 'freeEnded' : 'freeUntil')
    : past ? 'ended' : 'ends'
  return t(`accessDate.${key}`, { date: date.replace(/,\s*\d{1,2}:\d{2}.*$/, '') })
}
