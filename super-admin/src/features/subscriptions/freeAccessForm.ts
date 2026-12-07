import type { LimitsInput } from '@/api/complimentary'

export const MB = 1048576
export const LIMIT_FIELDS = ['vehicles', 'drivers', 'users', 'storage_bytes'] as const
export type LimitField = (typeof LIMIT_FIELDS)[number]
export type LimitText = Record<LimitField, string>

/** Blank means unlimited. Storage is typed in MB and sent in bytes. */
export function limitText(limits: LimitsInput | null | undefined): LimitText {
  const text = (value: number | null | undefined) => (value === null || value === undefined ? '' : String(value))
  const storage = limits?.storage_bytes
  return {
    vehicles: text(limits?.vehicles),
    drivers: text(limits?.drivers),
    users: text(limits?.users),
    storage_bytes: storage === null || storage === undefined ? '' : String(Math.round(storage / MB)),
  }
}

/** Returns null when a value is not a whole number the server would accept. */
export function parseLimits(text: LimitText): LimitsInput | null {
  const out: Record<LimitField, number | null> = { vehicles: null, drivers: null, users: null, storage_bytes: null }
  for (const field of LIMIT_FIELDS) {
    const raw = text[field].trim()
    if (raw === '') continue
    if (!/^\d{1,7}$/.test(raw)) return null
    const value = Number(raw)
    // The owner is a user, so a user limit below one would lock the company out of its own account.
    if (field === 'users' && value < 1) return null
    if (field !== 'storage_bytes' && value > 1000000) return null
    out[field] = field === 'storage_bytes' ? value * MB : value
  }
  return out
}

export const DURATIONS = ['lifetime', 'date', '30', '90', '180', '365'] as const
export type Duration = (typeof DURATIONS)[number]

export function durationBody(duration: Duration, date: string): { lifetime?: boolean; expires_on?: string; duration_days?: number } | null {
  if (duration === 'lifetime') return { lifetime: true }
  if (duration === 'date') return date === '' ? null : { expires_on: date }
  return { duration_days: Number(duration) }
}
