/** Display a decimal string exactly. Never coerce null or "" to 0. */
export function decimalText(value: string | null | undefined): { known: boolean; text: string } {
  if (value === null || value === undefined || value.trim() === '') {
    return { known: false, text: '' }
  }
  return { known: true, text: value }
}

/**
 * A server money string for display. Rupees use the symbol and Indian digit grouping; the digits
 * themselves are only separated, never parsed into a float, so nothing is rounded.
 */
export function formatMoney(value: string, currency?: string | null): string {
  const match = /^(-?)(\d+)(\.\d+)?$/.exec(value.trim())
  if (currency !== 'INR' || !match) return currency ? `${currency} ${value}` : value
  const [, sign = '', whole = '', fraction = ''] = match
  const last = whole.slice(-3)
  const rest = whole.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',')
  return `${sign}₹${rest ? `${rest},` : ''}${last}${fraction}`
}
