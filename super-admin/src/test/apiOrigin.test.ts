import { describe, expect, it } from 'vitest'
import { apiOrigin } from '@/api/client'

describe('apiOrigin', () => {
  it('keeps an origin and trims a pasted API path', () => {
    expect(apiOrigin(undefined)).toBe('')
    expect(apiOrigin('https://api.example.test/')).toBe('https://api.example.test')
    expect(apiOrigin('https://api.example.test/api/v1')).toBe('https://api.example.test')
    expect(apiOrigin('https://api.example.test/api/v1/')).toBe('https://api.example.test')
    expect(apiOrigin('https://api.example.test/api')).toBe('https://api.example.test')
  })
})
