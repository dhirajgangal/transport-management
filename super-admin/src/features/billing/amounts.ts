import type { InvoiceRow, PaymentRow } from '@/api/platform'

const settled = new Set(['succeeded', 'verified', 'paid'])

export function toCents(value: string): number {
  const negative = value.trim().startsWith('-')
  const [whole, fraction = ''] = value.trim().replace('-', '').split('.')
  const cents = Number(whole || '0') * 100 + Number(fraction.padEnd(2, '0').slice(0, 2))
  return negative ? -cents : cents
}

export function fromCents(cents: number): string {
  const sign = cents < 0 ? '-' : ''
  const absolute = Math.abs(cents)
  return `${sign}${Math.trunc(absolute / 100)}.${String(absolute % 100).padStart(2, '0')}`
}

export function receivedCents(invoice: InvoiceRow, payments: PaymentRow[]): number {
  return payments.reduce((sum, payment) => {
    if (payment.saas_invoice_id !== invoice.id || payment.currency !== invoice.currency || !settled.has(payment.status)) return sum
    return sum + toCents(payment.amount)
  }, 0)
}

export function outstandingCents(invoice: InvoiceRow, payments: PaymentRow[]): number {
  return toCents(invoice.total) - receivedCents(invoice, payments)
}
