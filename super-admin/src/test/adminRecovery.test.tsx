import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { AppShell } from '@/components/shell/AppShell'
import { CompanyListPage } from '@/features/companies/CompanyListPage'
import { DashboardPage } from '@/features/dashboard/DashboardPage'
import { SubscriptionDetailPage } from '@/features/subscriptions/SubscriptionDetailPage'
import { i18n } from '@/i18n'
import { useUi } from '@/state/ui'

function mount(element: React.ReactElement, path = '/', route = '/') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}>
    <Routes><Route path={route} element={element} /></Routes>
  </MemoryRouter></QueryClientProvider>)
  return client
}

afterEach(async () => {
  cleanup()
  vi.unstubAllGlobals()
  useUi.setState({ theme: 'system', locale: 'en' })
  await i18n.changeLanguage('en')
})

const failure = () => Response.json({ success: false, error: { code: 'invalid', message: 'Request rejected' } }, { status: 422 })
const emptyCompanies = () => Response.json({ data: { companies: [] }, meta: { total: 0, per_page: 20 } })

it('allows an invalid dashboard range to be corrected on the same screen', async () => {
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url.includes('/companies')) return emptyCompanies()
    if (url.endsWith('/health')) return Response.json({ data: { status: 'ok' } })
    if (url.includes('from=2027')) return failure()
    return Response.json({ data: {
      companies: { total: 1 }, subscriptions: {}, revenue: { contracted_mrr: [{ currency: 'INR', amount: '12.00' }] },
      upcoming_period_expirations: { count: 0, rows: [] }, growth: { has_activity: false },
    } })
  }))
  mount(<DashboardPage />)
  await screen.findByText('INR 12.00')
  fireEvent.change(screen.getByLabelText('To'), { target: { value: '2026-11-28' } })
  fireEvent.change(screen.getByLabelText('From'), { target: { value: '2027-01-01' } })
  expect(await screen.findByRole('alert')).toHaveTextContent('Request rejected')
  expect(screen.getByLabelText('To')).toHaveValue('2026-11-28')
  fireEvent.change(screen.getByLabelText('From'), { target: { value: '2026-11-01' } })
  expect(await screen.findByText('INR 12.00')).toBeVisible()
  expect(screen.queryByRole('alert')).toBeNull()
})

it('keeps unresolved entitlements unknown through catalog loading, failure and partial recovery', async () => {
  let release!: (response: Response) => void
  let retry = false
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url.endsWith('/features')) return retry
      ? Response.json({ data: { features: [{ code: 'known', name: 'Known', operational: true, availability: 'implemented' }] } })
      : new Promise<Response>((resolve) => { release = resolve })
    if (url.endsWith('/subscription')) return Response.json({ data: { company: { id: 7 }, subscription: null, entitlements: { feature_codes: ['known', 'missing'], limits: {} } } })
    if (url.endsWith('/usage')) return Response.json({ data: { usage: {}, limits: {} } })
    if (url.endsWith('/plans')) return Response.json({ data: { plans: [] } })
    if (url.endsWith('/billing')) return Response.json({ data: { payments: [], invoices: [] } })
    return Response.json({ data: { events: [] } })
  }))
  const client = mount(<SubscriptionDetailPage />, '/subscriptions/7', '/subscriptions/:companyId')
  expect(await screen.findByText('known · Unknown')).toBeVisible()
  release(failure())
  await waitFor(() => expect(client.getQueryState(['saas-features'])?.status).toBe('error'))
  expect(screen.getByText('known · Unknown')).toBeVisible()
  retry = true
  await act(async () => { await client.refetchQueries({ queryKey: ['saas-features'] }) })
  await waitFor(() => expect(screen.getByTestId('entitlement-known')).toHaveTextContent('KnownEnabled'))
  expect(screen.getByText('missing · Unknown')).toBeVisible()
})

it('distinguishes a failed company count from a confirmed empty directory', async () => {
  let recovered = false
  vi.stubGlobal('fetch', vi.fn(async (url: string) => url.includes('status-counts')
    ? Response.json({ data: { companies: recovered ? { total: 0 } : {} } }) : recovered ? emptyCompanies() : failure()))
  mount(<CompanyListPage />)
  await screen.findByRole('alert')
  const card = within(screen.getByText('All companies').closest('article')!)
  expect(card.getByText('Unavailable')).toBeVisible()
  expect(screen.queryByText(/Showing .* of 0/)).toBeNull()
  recovered = true
  fireEvent.click(screen.getByRole('button', { name: 'Retry' }))
  expect(await card.findByText('0')).toBeVisible()
  expect(screen.getByText('Showing 0–0 of 0')).toBeVisible()
})

it('retains independent theme and language failures and retries the selected account preference', async () => {
  const writes: unknown[] = []
  let recovered = false
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/preferences')) {
      writes.push(JSON.parse(String(init?.body)))
      return recovered ? Response.json({ data: { user: { id: 1 } } }) : failure()
    }
    if (url.endsWith('/session')) return Response.json({ data: { user: { name: 'Test admin' } } })
    return new Response(null, { status: 204 })
  }))
  mount(<AppShell />)
  await screen.findByText('Test admin')
  fireEvent.change(screen.getByTestId('theme-switch'), { target: { value: 'dark' } })
  await screen.findByText(i18n.t('common.themeUnsaved'))
  fireEvent.change(screen.getByTestId('language-switch'), { target: { value: 'gu' } })
  await waitFor(() => expect(screen.getAllByRole('alert')).toHaveLength(2))
  expect(screen.getByTestId('theme-switch')).toHaveValue('dark')
  expect(screen.getByTestId('language-switch')).toHaveValue('gu')
  recovered = true
  for (const key of ['common.themeUnsaved', 'common.localeUnsaved']) {
    const alert = screen.getByText(i18n.t(key)).closest('[role=alert]')!
    fireEvent.click(within(alert as HTMLElement).getByRole('button'))
    await waitFor(() => expect(alert).not.toBeInTheDocument())
  }
  expect(writes).toEqual([{ preferred_theme: 'dark' }, { locale: 'gu' }, { preferred_theme: 'dark' }, { locale: 'gu' }])
})
