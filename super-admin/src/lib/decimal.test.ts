import { describe, expect, it } from 'vitest'
import { decimalText } from '@/lib/decimal'

describe('decimalText', () => {
  it('keeps the decimal string', () => {
    expect(decimalText('100.50')).toEqual({ known: true, text: '100.50' })
  })

  it('does not turn null or blank into zero', () => {
    expect(decimalText(null).known).toBe(false)
    expect(decimalText(undefined).known).toBe(false)
    expect(decimalText('').known).toBe(false)
    expect(decimalText('0.00').text).toBe('0.00')
  })
})
