import { describe, expect, it } from 'vitest'
import { parseApiError } from '@/api/errors'

describe('parseApiError', () => {
  it('reads platform error codes', () => {
    const error = parseApiError(403, { success: false, error: { code: 'mfa_required', message: 'MFA' } })
    expect(error.code).toBe('mfa_required')
    expect(error.status).toBe(403)
  })

  it('reads Laravel validation errors', () => {
    const error = parseApiError(422, { message: 'Invalid', errors: { login: ['Invalid platform credentials.'] } })
    expect(error.code).toBe('validation_failed')
    expect(error.fieldErrors.login).toEqual(['Invalid platform credentials.'])
  })
})
