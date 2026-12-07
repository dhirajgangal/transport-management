import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { BillingPage } from '@/features/billing/BillingPage'
import { CompanyDetailPage } from '@/features/companies/CompanyDetailPage'
import { SubscriptionDetailPage } from '@/features/subscriptions/SubscriptionDetailPage'
import { i18n } from '@/i18n'
import { seedPlatformSession } from '@/test/session'

type Call = { url: string; method: string; body: unknown }

function mount(element: React.ReactElement, path: string, route: string, role: 'super_admin' | 'support' | null = 'super_admin') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  seedPlatformSession(client, role)
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}>
    <Routes><Route path={route} element={element} /></Routes>
  </MemoryRouter></QueryClientProvider>)
}

/** Records every request and answers through `respond`. */
function stub(respond: (call: Call) => Response | Promise<Response>) {
  const calls: Call[] = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const call = { url, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null }
    calls.push(call)
    return respond(call)
  }))
  return calls
}

afterEach(async () => {
  cleanup()
  vi.unstubAllGlobals()
  await i18n.changeLanguage('en')
})

const rejected = (message: string) => Response.json({ success: false, error: { code: 'invalid_state', message } }, { status: 422 })
const company = (status: string) => ({ id: 7, name: 'Harbor Cargo', code: 'HARBOR', status, currency: 'INR', timezone: 'Asia/Kolkata' })
const summary = { company_id: 7, member_count: 3, vehicle_count: 2, subscription_status: 'trial_active', plan_name: 'Growth', plan_version_id: 1, period_end: null, trial_ends_at: null }
const posts = (calls: Call[], suffix: string) => calls.filter((call) => call.method === 'POST' && call.url.endsWith(suffix))

function companyApi(state: { status: string; reactivate?: () => Response }) {
  return stub((call) => {
    if (call.url.includes('company-summaries')) return Response.json({ data: { summaries: [summary] } })
    if (call.url.endsWith('/reactivate')) {
      const response = state.reactivate?.() ?? Response.json({ data: { company: company('active') } })
      if (response.ok) state.status = 'active'
      return response
    }
    if (call.url.endsWith('/suspend')) {
      state.status = 'suspended'
      return Response.json({ data: { company: company('suspended') } })
    }
    return Response.json({ data: { company: company(state.status) } })
  })
}

it('confirms reactivation by company name, keeps a rejected attempt open with its reason, and sends one request per confirmation', async () => {
  let fail = true
  const calls = companyApi({ status: 'suspended', reactivate: () => (fail ? rejected('Subscription is not eligible.') : Response.json({ data: { company: company('active') } })) })
  mount(<CompanyDetailPage />, '/companies/7', '/companies/:companyId')
  fireEvent.click(await screen.findByTestId('company-reactivate'))
  const dialog = screen.getByRole('dialog')
  expect(within(dialog).getByText('Reactivate Harbor Cargo?')).toBeVisible()
  expect(posts(calls, '/reactivate')).toHaveLength(0)

  const confirm = within(dialog).getByRole('button', { name: 'Reactivate' })
  fireEvent.click(confirm)
  fireEvent.click(confirm)
  expect(await within(dialog).findByText(/Subscription is not eligible\./)).toBeVisible()
  expect(posts(calls, '/reactivate')).toHaveLength(1)

  fail = false
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Reactivate' }))
  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  expect(posts(calls, '/reactivate')).toHaveLength(2)
  expect(await screen.findByTestId('company-suspend')).toBeVisible()
})

it('rejects an over-long suspension reason before sending and sends a trimmed reason', async () => {
  const calls = companyApi({ status: 'active' })
  mount(<CompanyDetailPage />, '/companies/7', '/companies/:companyId')
  fireEvent.click(await screen.findByTestId('company-suspend'))
  const dialog = await screen.findByTestId('suspend-dialog')
  expect(within(dialog).getByText('Suspend Harbor Cargo?')).toBeVisible()
  const reason = within(dialog).getByRole('textbox')
  fireEvent.change(reason, { target: { value: 'x'.repeat(501) } })
  expect(within(dialog).getByText('Use 500 characters or fewer.')).toBeVisible()
  expect(within(dialog).getByTestId('confirm-suspend')).toBeDisabled()

  fireEvent.change(reason, { target: { value: '  Unpaid invoice  ' } })
  fireEvent.click(within(dialog).getByTestId('confirm-suspend'))
  await waitFor(() => expect(screen.queryByTestId('suspend-dialog')).toBeNull())
  expect(posts(calls, '/suspend').map((call) => call.body)).toEqual([{ reason: 'Unpaid invoice' }])
})

it('links the subscription row to the company subscription', async () => {
  companyApi({ status: 'trial' })
  mount(<CompanyDetailPage />, '/companies/7', '/companies/:companyId')
  const row = await screen.findByTestId('company-subscription')
  expect(await within(row).findByRole('link', { name: 'Growth · Trial' })).toHaveAttribute('href', '/subscriptions/7')
})

it('filters billing records and distinguishes an empty history from no matches', async () => {
  const invoice = (id: number, number: string, status: string) => ({ id, invoice_number: number, status, total: '100.00', currency: 'INR', issued_at: null, due_at: null })
  let empty = false
  stub(() => Response.json({ data: empty ? { invoices: [], payments: [] } : {
    invoices: [invoice(1, 'SAAS-INV-0001', 'paid'), invoice(2, 'SAAS-INV-0002', 'open')],
    payments: [{ id: 9, provider: 'manual', provider_reference: 'R1', currency: 'INR', amount: '100.00', status: 'verified', failure_code: null, verified_at: null }],
  } }))
  mount(<BillingPage />, '/subscriptions/7/billing', '/subscriptions/:companyId/billing')
  expect(await screen.findByText('SAAS-INV-0002')).toBeVisible()

  expect(screen.getByRole('option', { name: 'Paid' })).toHaveValue('paid')
  expect(screen.getByRole('option', { name: 'open' })).toHaveValue('open')
  fireEvent.change(screen.getByLabelText('Invoice status'), { target: { value: 'paid' } })
  expect(screen.queryByText('SAAS-INV-0002')).toBeNull()
  expect(screen.getByText('SAAS-INV-0001')).toBeVisible()
  fireEvent.change(screen.getByLabelText('Search invoice number'), { target: { value: '0002' } })
  expect(screen.getByTestId('invoices-empty')).toHaveTextContent('No records match these filters.')

  // The search box also narrows payments (by reference or invoice number), so clear it first.
  fireEvent.change(screen.getByLabelText('Search invoice number'), { target: { value: '' } })
  fireEvent.change(screen.getByLabelText('Payment status'), { target: { value: 'verified' } })
  expect(screen.getByTestId('payment-amount-9')).toBeVisible()

  cleanup()
  empty = true
  mount(<BillingPage />, '/subscriptions/7/billing', '/subscriptions/:companyId/billing')
  expect(await screen.findByTestId('invoices-empty')).toHaveTextContent('No invoices for this company.')
  expect(screen.getByTestId('payments-empty')).toHaveTextContent('No payment attempts for this company.')
})

it('sends only whole trial extensions from 1 to 365 days and offers no enforcement switch once it is on', async () => {
  const calls = stub((call) => {
    if (call.url.endsWith('/features')) return Response.json({ data: { features: [] } })
    if (call.url.endsWith('/plans')) return Response.json({ data: { plans: [] } })
    if (call.url.endsWith('/subscription')) return Response.json({ data: {
      company: { id: 7, subscription_enforcement: true, subscription_onboarded_at: null },
      subscription: { id: 31, status: 'trial_active', plan: null, plan_version: null },
      entitlements: { feature_codes: [], limits: {} },
    } })
    if (call.url.endsWith('/usage')) return Response.json({ data: { usage: {}, limits: {} } })
    if (call.url.endsWith('/billing')) return Response.json({ data: { invoices: [], payments: [] } })
    if (call.url.endsWith('/extend-trial')) return Response.json({ data: { subscription: { id: 31, status: 'trial_active' } } })
    return Response.json({ data: { events: [] } })
  })
  mount(<SubscriptionDetailPage />, '/subscriptions/7', '/subscriptions/:companyId')
  const days = await screen.findByTestId('extend-days')
  const extend = screen.getByTestId('extend-trial')
  fireEvent.click(screen.getByRole('tab', { name: 'Manage' }))
  expect(screen.queryByTestId('enable-enforcement')).toBeNull()
  expect(screen.getByTestId('enforcement-state')).toHaveTextContent('On')

  for (const value of ['0', '366', '7.5', '10oops', '', '-3']) {
    fireEvent.change(days, { target: { value } })
    expect(extend).toBeDisabled()
    expect(screen.getByText('Enter a whole number of days from 1 to 365.')).toBeVisible()
  }
  fireEvent.change(days, { target: { value: ' 30 ' } })
  expect(extend).toBeEnabled()
  fireEvent.click(extend)
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirm' }))
  await waitFor(() => expect(posts(calls, '/extend-trial')).toHaveLength(1))
  expect(posts(calls, '/extend-trial')[0].body).toEqual({ extra_days: 30 })
})

it('keeps a rejected subscription action visible when confirmation is pressed twice', async () => {
  let release!: (response: Response) => void
  const calls = stub((call) => {
    if (call.url.endsWith('/features')) return Response.json({ data: { features: [] } })
    if (call.url.endsWith('/plans')) return Response.json({ data: { plans: [] } })
    if (call.url.endsWith('/subscription')) return Response.json({ data: {
      company: { id: 7, subscription_enforcement: false, subscription_onboarded_at: null },
      subscription: { id: 31, status: 'active', plan: null, plan_version: null },
      entitlements: { feature_codes: [], limits: {} },
    } })
    if (call.url.endsWith('/usage')) return Response.json({ data: { usage: {}, limits: {} } })
    if (call.url.endsWith('/billing')) return Response.json({ data: { invoices: [], payments: [] } })
    if (call.url.endsWith('/suspend')) return new Promise<Response>((resolve) => { release = resolve })
    return Response.json({ data: { events: [] } })
  })
  mount(<SubscriptionDetailPage />, '/subscriptions/7', '/subscriptions/:companyId')
  fireEvent.click(await screen.findByTestId('suspend-subscription'))
  const confirm = within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirm' })
  fireEvent.click(confirm)
  fireEvent.click(confirm)
  await waitFor(() => expect(posts(calls, '/suspend')).toHaveLength(1))
  expect(screen.getByRole('dialog')).toBeVisible()
  release(rejected('Subscription is locked.'))
  expect(await screen.findByText('Subscription is locked.')).toBeVisible()
  expect(posts(calls, '/suspend')).toHaveLength(1)
})

it('keeps every company and subscription write disabled for the read-only support role', async () => {
  const calls = companyApi({ status: 'trial' })
  mount(<CompanyDetailPage />, '/companies/7', '/companies/:companyId', 'support')
  expect(await screen.findByTestId('read-only-notice')).toHaveTextContent('Your platform role is read-only.')
  expect(screen.getByTestId('company-activate')).toBeDisabled()
  expect(screen.getByTestId('company-suspend')).toBeDisabled()
  fireEvent.click(screen.getByTestId('company-suspend'))
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0)
})

it('treats an unknown or missing platform role as read-only', async () => {
  companyApi({ status: 'active' })
  mount(<CompanyDetailPage />, '/companies/7', '/companies/:companyId', null)
  expect(await screen.findByTestId('read-only-notice')).toBeVisible()
  expect(screen.getByTestId('company-suspend')).toBeDisabled()
})

it('shows the invoice each payment belongs to, using the server association', async () => {
  stub(() => Response.json({ data: {
    invoices: [{ id: 1, invoice_number: 'SAAS-INV-0001', status: 'paid', total: '100.00', currency: 'INR', issued_at: null, due_at: null }],
    payments: [
      { id: 9, saas_invoice_id: 1, provider: 'manual', provider_reference: 'R1', currency: 'INR', amount: '100.00', status: 'verified', failure_code: null, verified_at: null },
      { id: 10, saas_invoice_id: 55, provider: 'manual', provider_reference: 'R2', currency: 'INR', amount: '50.00', status: 'verified', failure_code: null, verified_at: null },
      { id: 11, saas_invoice_id: null, provider: 'manual', provider_reference: 'R3', currency: 'INR', amount: '10.00', status: 'pending', failure_code: null, verified_at: null },
    ],
  } }))
  mount(<BillingPage />, '/subscriptions/7/billing', '/subscriptions/:companyId/billing')
  expect(await within(await screen.findByTestId('payment-invoice-9')).findByRole('link', { name: 'SAAS-INV-0001' })).toHaveAttribute('href', '/subscriptions/7/invoices/1')
  expect(within(screen.getByTestId('payment-invoice-10')).getByRole('link', { name: 'Invoice 55' })).toHaveAttribute('href', '/subscriptions/7/invoices/55')
  expect(screen.getByTestId('payment-invoice-11')).toHaveTextContent('Not linked to an invoice')
})

it('offers no invoice, payment or plan change controls to a company without a subscription', async () => {
  stub((call) => {
    if (call.url.endsWith('/features')) return Response.json({ data: { features: [] } })
    if (call.url.endsWith('/plans')) return Response.json({ data: { plans: [] } })
    if (call.url.endsWith('/subscription')) return Response.json({ data: { company: { id: 7, subscription_enforcement: false, subscription_onboarded_at: null }, access_type: 'none', subscription: null, entitlements: { feature_codes: [], limits: {} } } })
    if (call.url.endsWith('/usage')) return Response.json({ data: { usage: {}, limits: {} } })
    if (call.url.endsWith('/billing')) return Response.json({ data: { invoices: [], payments: [] } })
    return Response.json({ data: { events: [] } })
  })
  mount(<SubscriptionDetailPage />, '/subscriptions/7', '/subscriptions/:companyId')
  expect(await screen.findByTestId('enable-enforcement')).toBeInTheDocument()
  expect(screen.queryByText('Issue invoice')).toBeNull()
  expect(screen.queryByTestId('apply-plan-change')).toBeNull()
  expect(screen.queryByTestId('suspend-subscription')).toBeNull()
})

it('lets a company whose free access was revoked start a trial or take a plan again', async () => {
  stub((call) => {
    if (call.url.endsWith('/features')) return Response.json({ data: { features: [] } })
    if (call.url.endsWith('/plans')) return Response.json({ data: { plans: [] } })
    if (call.url.endsWith('/subscription')) return Response.json({ data: { company: { id: 7, subscription_enforcement: true, subscription_onboarded_at: null }, access_type: 'cancelled', subscription: { id: 31, status: 'cancelled', is_complimentary: true, plan: null, plan_version: null }, entitlements: { feature_codes: [], limits: {} } } })
    if (call.url.endsWith('/usage')) return Response.json({ data: { usage: {}, limits: {} } })
    if (call.url.endsWith('/billing')) return Response.json({ data: { invoices: [], payments: [] } })
    return Response.json({ data: { events: [] } })
  })
  mount(<SubscriptionDetailPage />, '/subscriptions/7', '/subscriptions/:companyId')
  expect(await screen.findByText('Start trial')).toBeInTheDocument()
  expect(screen.getByText('Assign plan')).toBeInTheDocument()
  expect(screen.queryByText('Issue invoice')).toBeNull()
  expect(screen.queryByTestId('cancel-subscription')).toBeNull()
  expect(screen.queryByTestId('suspend-subscription')).toBeNull()
})
