import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { AuditEventPage } from '@/features/audit/AuditEventPage'
import { AuditLogPage } from '@/features/audit/AuditLogPage'
import { DashboardPage } from '@/features/dashboard/DashboardPage'
import { i18n } from '@/i18n'
import { formatBusinessDate } from '@/lib/datetime'

function mount(element: React.ReactElement, path = '/', route = '/') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}>
    <Routes><Route path={route} element={element} /></Routes>
  </MemoryRouter></QueryClientProvider>)
}

function stub(respond: (url: string) => Response) {
  const urls: string[] = []
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    urls.push(url)
    return respond(url)
  }))
  return urls
}

afterEach(async () => {
  cleanup()
  vi.unstubAllGlobals()
  await i18n.changeLanguage('en')
})

const failure = () => Response.json({ success: false, error: { code: 'invalid', message: 'Request rejected' } }, { status: 422 })
const dashboard = (runtime: { live_gateway_enabled: boolean; automatic_renewal_charges_enabled: boolean }) => ({ data: {
  period: { from: '2026-06-01', to: '2026-11-26', timezone: 'Asia/Kolkata' },
  companies: { total: 1 }, subscriptions: {}, revenue: { contracted_mrr: [] },
  upcoming_period_expirations: { count: 0, rows: [] }, growth: { has_activity: false },
  runtime: { ...runtime, test_provider: 'test' },
} })

it('reports the period and runtime settings the server applied, and keeps the approved sentence until it loads', async () => {
  let loaded = false
  stub((url) => {
    if (url.includes('/companies')) return Response.json({ data: { companies: [] }, meta: { total: 0, per_page: 1 } })
    if (url.endsWith('/health')) return Response.json({ data: { status: 'ok' } })
    return loaded ? Response.json(dashboard({ live_gateway_enabled: true, automatic_renewal_charges_enabled: false })) : failure()
  })
  mount(<DashboardPage />)
  await screen.findAllByRole('alert')
  expect(screen.getByTestId('gateway-state')).toHaveTextContent('The live payment gateway is off.')
  expect(screen.queryByTestId('dashboard-period')).toBeNull()

  loaded = true
  fireEvent.click(screen.getAllByRole('button', { name: 'Retry' }).at(-1)!)
  expect(await screen.findByTestId('dashboard-period')).toHaveTextContent('Period 1 Jun 2026 to 26 Nov 2026 (Asia/Kolkata)')
  expect(screen.getByTestId('gateway-state')).toHaveTextContent('The live payment gateway is on.')
  expect(screen.getByTestId('renewal-charges')).toHaveTextContent('Automatic renewal charges are off.')
})

it('formats business dates without shifting them and rejects impossible dates', () => {
  expect(formatBusinessDate('2026-11-26', 'en')).toBe('26 Nov 2026')
  expect(formatBusinessDate('2026-02-30', 'en')).toBeNull()
  expect(formatBusinessDate('2026-11-26T00:00:00Z', 'en')).toBeNull()
  expect(formatBusinessDate(null, 'en')).toBeNull()
})

const events = [
  { id: 41, actor_user_id: 1, company_id: 7, action: 'platform.company.suspended', subject_type: 'company', subject_id: 7, meta: {}, created_at: null },
  { id: 42, actor_user_id: 1, company_id: null, action: 'saas.plan.updated', subject_type: 'plan', subject_id: 3, meta: {}, created_at: null },
]

it('attributes audit events to a company or the platform and blocks a malformed company filter', async () => {
  const urls = stub(() => Response.json({ data: { audit_events: events }, meta: { page: 1, per_page: 25, total: 2 } }))
  mount(<AuditLogPage />, '/audit', '/audit')
  expect(await screen.findByRole('link', { name: 'Company 7' })).toHaveAttribute('href', '/companies/7')
  expect(screen.getByTestId('audit-company-42')).toHaveTextContent('Platform')

  const filter = screen.getByLabelText('Company id')
  const apply = within(filter.closest('form')!).getByRole('button', { name: 'Filters' })
  for (const value of ['abc', '0', '7.5', '-7']) {
    fireEvent.change(filter, { target: { value } })
    expect(apply).toBeDisabled()
    expect(screen.getByText('Enter a company ID as a positive whole number.')).toBeVisible()
  }
  fireEvent.submit(filter.closest('form')!)
  expect(urls.some((url) => url.includes('company_id='))).toBe(false)

  fireEvent.change(filter, { target: { value: ' 7 ' } })
  fireEvent.click(apply)
  await waitFor(() => expect(urls.some((url) => url.includes('company_id=7'))).toBe(true))
})

it('shows the company on an audit event detail', async () => {
  stub(() => Response.json({ data: { audit_event: events[0] } }))
  mount(<AuditEventPage />, '/audit/41', '/audit/:eventId')
  expect(await screen.findByTestId('audit-detail-company')).toHaveTextContent('Company 7')
})
