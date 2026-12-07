import { describe, expect, it } from 'vitest'
import { decimalText, formatMoney } from '@/lib/decimal'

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

describe('formatMoney', () => {
  it('groups rupees the Indian way without changing the digits', () => {
    expect(formatMoney('2499.50', 'INR')).toBe('₹2,499.50')
    expect(formatMoney('123456789.00', 'INR')).toBe('₹12,34,56,789.00')
    expect(formatMoney('-100000.10', 'INR')).toBe('-₹1,00,000.10')
    expect(formatMoney('999', 'INR')).toBe('₹999')
    expect(formatMoney('2499.50', 'USD')).toBe('USD 2499.50')
  })
})
