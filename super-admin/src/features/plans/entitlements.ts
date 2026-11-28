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
    limit_storage_bytes: text(version.limit_storage_bytes),
    feature_codes: (version.feature_codes ?? []).filter((code) => !TEST_ONLY.has(code)),
  }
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
  feature_codes: [],
})

const MONEY = /^\d+(\.\d{1,2})?$/

const limitKeys = ['limit_vehicles', 'limit_drivers', 'limit_users', 'limit_storage_bytes'] as const

function invalidInteger(text: string, minimum: number) {
  return text !== '' && (!/^\d+$/.test(text) || !Number.isSafeInteger(Number(text)) || Number(text) < minimum)
}

export function invalidPlanNumbers(draft: VersionDraft) {
  return limitKeys.some((key) => invalidInteger(draft[key], 0)) ||
    (draft.trial_enabled && invalidInteger(draft.trial_days, 1))
}

export function versionPayload(draft: VersionDraft): SaasPlanVersionInput {
  if (invalidPlanNumbers(draft)) throw new RangeError('Invalid plan limit or trial duration')
  const payload: SaasPlanVersionInput = {
    trial_enabled: draft.trial_enabled,
    feature_codes: draft.feature_codes,
  }
  const currency = draft.currency.trim().toUpperCase()
  if (currency) payload.currency = currency
  const monthly = draft.price_monthly.trim()
  const yearly = draft.price_yearly.trim()
  if (monthly) payload.price_monthly = monthly
  if (yearly) payload.price_yearly = yearly
  if (draft.trial_enabled && draft.trial_days.trim()) payload.trial_days = Number(draft.trial_days)
  for (const key of limitKeys) {
    if (draft[key] !== '') payload[key] = Number(draft[key])
  }
  return payload
}

export function moneyError(value: string): boolean {
  const trimmed = value.trim()
  return trimmed !== '' && !MONEY.test(trimmed)
}
