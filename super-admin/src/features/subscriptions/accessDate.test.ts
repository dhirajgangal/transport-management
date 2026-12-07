import { describe, expect, it } from 'vitest'
import { i18n } from '@/i18n'
import { accessDate } from '@/features/subscriptions/accessDate'

const now = new Date('2026-12-07T00:00:00Z').getTime()
const say = (row: Parameters<typeof accessDate>[2]) => accessDate(i18n.t, 'en', row, now)

describe('accessDate', () => {
  it('gives no date to a company without a subscription', () => {
    expect(say({ access_type: 'none', period_end: '2027-01-15T09:30:00Z' })).toBeNull()
  })

  it('names what the date means', () => {
    expect(say({ access_type: 'lifetime' })).toBe('Never expires')
    expect(say({ access_type: 'trial', trial_ends_at: '2026-12-14T09:30:00Z' })).toMatch(/^Trial ends 14 Dec/)
    expect(say({ access_type: 'complimentary', period_end: '2026-12-22T09:30:00Z' })).toMatch(/^Free until 22 Dec/)
    expect(say({ access_type: 'paid', period_end: '2027-01-01T09:30:00Z' })).toMatch(/^Ends 1 Jan/)
    expect(say({ access_type: 'paid', period_end: '2027-01-01T09:30:00Z', renews: true })).toMatch(/^Renews 1 Jan/)
    expect(say({ access_type: 'expired', period_end: '2026-11-01T09:30:00Z' })).toMatch(/^Ended 1 Nov/)
  })
})
