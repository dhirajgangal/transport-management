import { describe, expect, it } from 'vitest'
import { isSyntheticProvider, limitKind, limitLabel, redactRecord, usageWidth } from '@/features/subscriptions/limits'

describe('subscription limits', () => {
  it('keeps zero, unknown, unlimited, and over-limit distinct', () => {
    expect(limitKind(0, 10)).toBe('zero')
    expect(limitKind(undefined, 10)).toBe('unknown')
    expect(limitKind(2, null)).toBe('unlimited')
    expect(limitKind(0, null)).toBe('zero')
    expect(limitKind(11, 10)).toBe('over')
    expect(limitKind(4, 10)).toBe('within')
  })

  it('does not turn a null limit into zero', () => {
    expect(limitLabel(null, 'Unlimited', 'Unknown')).toBe('Unlimited')
    expect(limitLabel(0, 'Unlimited', 'Unknown')).toBe('0')
    expect(usageWidth(3, null)).toBeNull()
    expect(usageWidth(15, 10)).toBe(100)
  })

  it('redacts secrets and marks the test provider', () => {
    expect(redactRecord({ action: 'login', password: 'secret', nested: { token: 'abc' } })).toEqual({
      action: 'login',
      password: '[redacted]',
      nested: { token: '[redacted]' },
    })
    expect(isSyntheticProvider('test')).toBe(true)
    expect(isSyntheticProvider('bank')).toBe(false)
  })
})
