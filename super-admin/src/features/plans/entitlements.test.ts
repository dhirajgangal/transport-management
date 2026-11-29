import { describe, expect, it } from 'vitest'
import type { SaasFeature, SaasPlan } from '@/api/types'
import { emptyVersionDraft, canGrantOnPlan, draftFromVersion, featureKind, filterPlans, paginate, versionPayload, type VersionDraft } from '@/features/plans/entitlements'

const feature = (code: string, availability: SaasFeature['availability'], operational = availability !== 'planned'): SaasFeature => ({
  code,
  name: code,
  availability,
  is_active: true,
  operational,
})

describe('plan entitlements', () => {
  it('keeps planned and synthetic features off customer plans', () => {
    expect(canGrantOnPlan(feature('fastag.auto_sync', 'planned'))).toBe(false)
    expect(canGrantOnPlan(feature('fastag.live_sync', 'planned'))).toBe(false)
    expect(canGrantOnPlan(feature('eta.provider', 'planned'))).toBe(false)
    expect(featureKind(feature('fastag.sync.synthetic', 'available'))).toBe('synthetic')
    expect(canGrantOnPlan(feature('fastag.sync.synthetic', 'available'))).toBe(false)
    expect(canGrantOnPlan(feature('vehicles.manage', 'available'))).toBe(true)
  })

  it('sends prices as decimal strings and clears blank limits', () => {
    const draft: VersionDraft = {
      currency: 'inr',
      price_monthly: '499.50',
      price_yearly: '',
      trial_enabled: true,
      trial_days: '10',
      limit_vehicles: '3',
      limit_drivers: '',
      limit_users: '',
      limit_storage_bytes: '0',
      storage_unit: 'gb',
      feature_codes: ['vehicles.manage'],
    }
    const payload = versionPayload(draft)
    expect(payload.price_monthly).toBe('499.50')
    expect(payload.price_yearly).toBeNull()
    expect(payload.currency).toBe('INR')
    expect(payload.limit_drivers).toBeNull()
    expect(payload.limit_storage_bytes).toBe(0)
    expect(typeof payload.price_monthly).toBe('string')
  })

  it('copies the current version into the next draft without turning null into zero', () => {
    const draft = draftFromVersion({
      id: 1,
      saas_plan_id: 1,
      version_number: 1,
      currency: 'INR',
      price_monthly: '499.50',
      price_yearly: null,
      trial_enabled: true,
      trial_days: 9,
      limit_vehicles: 4,
      limit_drivers: null,
      is_current: true,
      feature_codes: ['vehicles.manage', 'fastag.sync.synthetic'],
    })
    expect(draft.price_monthly).toBe('499.50')
    expect(draft.price_yearly).toBe('')
    expect(draft.limit_drivers).toBe('')
    expect(draft.limit_vehicles).toBe('4')
    expect(draft.feature_codes).toEqual(['vehicles.manage'])
  })

  it('filters and paginates the loaded plan list', () => {
    const plans = [
      { id: 1, code: 'A', name: 'Alpha', status: 'active' },
      { id: 2, code: 'B', name: 'Beta', status: 'archived' },
    ] as SaasPlan[]
    expect(filterPlans(plans, 'alp', 'all')).toHaveLength(1)
    expect(filterPlans(plans, '', 'archived').map((plan) => plan.code)).toEqual(['B'])
    expect(paginate(plans, 2, 1).rows).toEqual([plans[1]])
  })
})

it('rejects malformed and unsafe limits and trial durations before serialization', () => {
  const draft = emptyVersionDraft()
  for (const value of [' ', '-1', '5.9', '10oops', 'words', '1e3', '9007199254740992']) {
    for (const field of ['limit_vehicles', 'limit_drivers', 'limit_users', 'limit_storage_bytes']) {
      expect(() => versionPayload({ ...draft, [field]: value })).toThrow(RangeError)
    }
    expect(() => versionPayload({ ...draft, trial_enabled: true, trial_days: value })).toThrow(RangeError)
  }
  expect(() => versionPayload({ ...draft, trial_enabled: true, trial_days: '0' })).toThrow(RangeError)
})
