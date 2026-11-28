import { afterEach, expect, it, vi } from 'vitest'
import { applyPlanChange, latestInvoicePayment, showBilling } from './platform'

afterEach(() => vi.unstubAllGlobals())

it('applies through the company-scoped route only, so the server can bind the request to the company', async () => {
  const fetch = vi.fn().mockResolvedValue(Response.json({ data: {} }))
  vi.stubGlobal('fetch', fetch)
  await applyPlanChange(7, '41', new AbortController().signal)
  expect(fetch).toHaveBeenCalledTimes(1)
  expect(fetch.mock.calls[0][0]).toMatch(/\/platform\/saas\/companies\/7\/plan-change-requests\/41\/apply$/)
  expect(fetch.mock.calls[0][1].method).toBe('POST')
})

it('refuses a malformed request or company id without sending anything', async () => {
  const fetch = vi.fn()
  vi.stubGlobal('fetch', fetch)
  for (const [company, request] of [[7, '41.5'], [7, '0'], [7, 'abc'], [0, '41'], [Number.NaN, '41']] as const) {
    await expect(applyPlanChange(company, request, new AbortController().signal)).rejects.toThrow('unverified')
  }
  expect(fetch).not.toHaveBeenCalled()
})

it('preserves only explicit invoice associations through the company billing mapper', async () => {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ data: {
    invoices: [{ id: 10 }, { id: 11 }, { id: 12 }],
    payments: [{ id: 3 }, { id: 2, saas_invoice_id: 11 }, { id: 1, saas_invoice_id: 10 }],
  } })))
  const { data } = await showBilling(7)
  expect(latestInvoicePayment(data.payments, 10)?.id).toBe(1)
  expect(latestInvoicePayment(data.payments, 11)?.id).toBe(2)
  expect(latestInvoicePayment(data.payments, 12)).toBeUndefined()
  expect(latestInvoicePayment(data.payments, undefined)).toBeUndefined()
})
