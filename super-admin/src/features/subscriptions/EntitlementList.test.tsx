import { cleanup, render, screen } from '@testing-library/react'
import { afterEach, expect, it } from 'vitest'
import type { SaasFeature } from '@/api/types'
import { EntitlementList } from '@/features/subscriptions/EntitlementList'

afterEach(cleanup)

const catalog: SaasFeature[] = [
  { code: 'diesel.manage', name: 'Diesel', availability: 'available', is_active: true, operational: true },
  { code: 'expenses.manage', name: 'Expenses', availability: 'available', is_active: true, operational: true },
  { code: 'eta.provider', name: 'ETA provider', availability: 'planned', is_active: true, operational: false },
  { code: 'fastag.sync.synthetic', name: 'Synthetic sync', availability: 'available', is_active: true, operational: true },
]
const text = (code: string) => screen.getByTestId(`entitlement-${code}`).textContent

it('tells enabled, disabled, planned and test-only apart', () => {
  // A planned code in a subscription is still shown as planned, never as working.
  render(<EntitlementList held={['diesel.manage', 'eta.provider']} enforced catalog={catalog} />)
  expect(text('diesel.manage')).toBe('DieselEnabled')
  expect(text('expenses.manage')).toBe('ExpensesDisabled')
  expect(text('eta.provider')).toBe('ETA providerPlanned')
  expect(text('fastag.sync.synthetic')).toBe('Synthetic syncTest only')
  expect(screen.queryByTestId('entitlements-open')).toBeNull()
})

it('says so when the company is not under enforcement', () => {
  render(<EntitlementList held={[]} enforced={false} catalog={catalog} />)
  expect(screen.getByTestId('entitlements-open')).toBeVisible()
  expect(text('expenses.manage')).toBe('ExpensesEnabled')
  expect(text('eta.provider')).toBe('ETA providerPlanned')
})
