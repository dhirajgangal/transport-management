import type { SaasFeature, SaasPlan, SaasPlanVersion, SaasPlanVersionInput } from '@/api/types'

export const PAGE_SIZE = 8

const TEST_ONLY = new Set(['fastag.sync.synthetic'])

export type FeatureKind = 'planned' | 'synthetic' | 'implemented' | 'available'

export function featureKind(feature: Pick<SaasFeature, 'code' | 'availability' | 'operational'>): FeatureKind {
  if (TEST_ONLY.has(feature.code)) return 'synthetic'
  if (feature.availability === 'planned' || !feature.operational) return 'planned'
  return feature.availability === 'implemented' ? 'implemented' : 'available'
}

/** Customer plan benefits. Planned and test-only codes stay off the checkbox. */
export function canGrantOnPlan(feature: Pick<SaasFeature, 'code' | 'availability' | 'operational'>): boolean {
  const kind = featureKind(feature)
  return kind === 'available' || kind === 'implemented'
}

export function filterPlans(plans: SaasPlan[], query: string, status: 'all' | 'active' | 'archived'): SaasPlan[] {
  const needle = query.trim().toLowerCase()
  return plans.filter((plan) => {
    if (status !== 'all' && plan.status !== status) return false
    if (!needle) return true
    return plan.name.toLowerCase().includes(needle) || plan.code.toLowerCase().includes(needle)
  })
}

export function paginate<T>(rows: T[], page: number, perPage: number): { page: number; pages: number; rows: T[] } {
  const pages = Math.max(1, Math.ceil(rows.length / perPage))
  const safe = Math.min(Math.max(page, 1), pages)
  const start = (safe - 1) * perPage
  return { page: safe, pages, rows: rows.slice(start, start + perPage) }
}

const STORAGE_GB = 1073741824

export type VersionDraft = {
  currency: string
  price_monthly: string
  price_yearly: string
  trial_enabled: boolean
  trial_days: string
  limit_vehicles: string
  limit_drivers: string
  limit_users: string
  limit_storage_bytes: string
  storage_unit: 'gb' | 'bytes'
  feature_codes: string[]
}

export function draftFromVersion(version: SaasPlanVersion): VersionDraft {
  const text = (value: number | null | undefined) => (value === null || value === undefined ? '' : String(value))
  return {
    currency: version.currency ?? '',
    price_monthly: version.price_monthly ?? '',
    price_yearly: version.price_yearly ?? '',
    trial_enabled: version.trial_enabled,
    trial_days: text(version.trial_days),
    limit_vehicles: text(version.limit_vehicles),
    limit_drivers: text(version.limit_drivers),
    limit_users: text(version.limit_users),
    limit_storage_bytes: storageText(version.limit_storage_bytes).text,
    storage_unit: storageText(version.limit_storage_bytes).unit,
    feature_codes: (version.feature_codes ?? []).filter((code) => !TEST_ONLY.has(code)),
  }
}

function storageText(value: number | null | undefined): { text: string; unit: 'gb' | 'bytes' } {
  if (value === null || value === undefined) return { text: '', unit: 'gb' }
  if (value % STORAGE_GB === 0) return { text: String(value / STORAGE_GB), unit: 'gb' }
  return { text: String(value), unit: 'bytes' }
}

export const emptyVersionDraft = (): VersionDraft => ({
  currency: '',
  price_monthly: '',
  price_yearly: '',
  trial_enabled: false,
  trial_days: '',
  limit_vehicles: '',
  limit_drivers: '',
  limit_users: '',
  limit_storage_bytes: '',
  storage_unit: 'gb',
  feature_codes: [],
})

const MONEY = /^\d+(\.\d{1,2})?$/

function invalidInteger(text: string, minimum: number) {
  return text !== '' && (!/^\d+$/.test(text) || !Number.isSafeInteger(Number(text)) || Number(text) < minimum)
}

function storageBytes(draft: VersionDraft): number | null {
  if (draft.limit_storage_bytes === '') return null
  const amount = Number(draft.limit_storage_bytes)
  return draft.storage_unit === 'bytes' ? amount : amount * STORAGE_GB
}

export function invalidPlanNumbers(draft: VersionDraft) {
  const bytes = storageBytes(draft)
  return (['limit_vehicles', 'limit_drivers', 'limit_users'] as const).some((key) => invalidInteger(draft[key], 0)) ||
    invalidInteger(draft.limit_storage_bytes, 0) ||
    (bytes !== null && !Number.isSafeInteger(bytes)) ||
    (draft.trial_enabled && (draft.trial_days.trim() === '' || invalidInteger(draft.trial_days, 1)))
}

function moneyOrNull(value: string): string | null {
  const trimmed = value.trim()
  if (!trimmed) return null
  const [whole, fraction = ''] = trimmed.split('.')
  return `${whole}.${fraction.padEnd(2, '0').slice(0, 2)}`
}

export function versionPayload(draft: VersionDraft): SaasPlanVersionInput {
  if (invalidPlanNumbers(draft)) throw new RangeError('Invalid plan limit or trial duration')
  return {
    currency: draft.currency.trim().toUpperCase() || 'INR',
    price_monthly: moneyOrNull(draft.price_monthly),
    price_yearly: moneyOrNull(draft.price_yearly),
    trial_enabled: draft.trial_enabled,
    trial_days: draft.trial_enabled ? Number(draft.trial_days) : null,
    limit_vehicles: draft.limit_vehicles === '' ? null : Number(draft.limit_vehicles),
    limit_drivers: draft.limit_drivers === '' ? null : Number(draft.limit_drivers),
    limit_users: draft.limit_users === '' ? null : Number(draft.limit_users),
    limit_storage_bytes: storageBytes(draft),
    feature_codes: draft.feature_codes,
  }
}

export function versionMatches(draft: VersionDraft, version: SaasPlanVersion | null | undefined): boolean {
  if (!version) return false
  return JSON.stringify(versionPayload(draft)) === JSON.stringify(versionPayload(draftFromVersion(version)))
}

export function moneyError(value: string): boolean {
  const trimmed = value.trim()
  return trimmed !== '' && !MONEY.test(trimmed)
}
