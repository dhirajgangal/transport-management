import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { FreeAccessPanel } from '@/features/subscriptions/FreeAccessPanel'
import { MB, limitText, parseLimits } from '@/features/subscriptions/freeAccessForm'
import { seedPlatformSession } from '@/test/session'
import { en } from '@/i18n/locales/en'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

const features = [
  { code: 'vehicles.manage', name: 'Vehicles', module_group: 'fleet', in_all: true },
  { code: 'sync.offline', name: 'Offline synchronization', module_group: 'sync', in_all: true },
  { code: 'fastag.sync.synthetic', name: 'Synthetic sync', module_group: 'fastag', in_all: false },
]

const record = {
  subscription_id: 4, status: 'active', access_type: 'complimentary', lifetime: false, plan_name: 'Complimentary access',
  reason: 'Pilot', started_at: '2026-12-01T00:00:00Z', ends_at: '2027-01-01T00:00:00Z', feature_codes: ['vehicles.manage'],
  limits: { vehicles: 5, drivers: null, users: null, storage_bytes: null },
  events: [{ id: 1, event_type: 'complimentary.granted', from_status: null, to_status: 'active', reason: 'Pilot', actor_name: 'Asha', occurred_at: '2026-12-01T00:00:00Z' }],
}

function mount(overview: object, role: 'super_admin' | 'support' = 'super_admin') {
  const calls: Array<{ url: string; method: string; body: Record<string, unknown> | null }> = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const method = init.method ?? 'GET'
    calls.push({ url, method, body: typeof init.body === 'string' ? JSON.parse(init.body) : null })
    if (url.includes('/saas/plans')) return Response.json({ data: { plans: [] } })
    return Response.json({ data: overview })
  }))
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  seedPlatformSession(client, role)
  render(<QueryClientProvider client={client}><FreeAccessPanel companyId={7} /></QueryClientProvider>)
  return calls
}

const base = { company: { id: 7, name: 'Harbor Cargo', status: 'active' }, approved_features: features, unpaid_invoices: 0 }

it('grants lifetime access with every approved feature and unlimited resources, only with a reason', async () => {
  const calls = mount({ ...base, access_type: 'paid', current_is_complimentary: false, history: [] })
  fireEvent.click(await screen.findByTestId('free-access-grant'))
  expect(screen.getByTestId('free-access-replaces')).toBeVisible()
  expect(screen.getByTestId('feature-sync.offline')).toBeChecked()
  expect(screen.getByTestId('feature-fastag.sync.synthetic')).not.toBeChecked()
  expect(screen.getByTestId('free-access-confirm')).toBeDisabled()

  fireEvent.change(screen.getByTestId('free-access-reason'), { target: { value: ' Founding customer ' } })
  fireEvent.click(screen.getByTestId('free-access-confirm'))
  await waitFor(() => expect(calls.some((call) => call.method === 'POST')).toBe(true))
  expect(calls.find((call) => call.method === 'POST')).toMatchObject({
    url: expect.stringContaining('/saas/companies/7/complimentary'),
    body: {
      lifetime: true, plan_id: null, reason: 'Founding customer', feature_codes: ['vehicles.manage', 'sync.offline'],
      limits: { vehicles: null, drivers: null, users: null, storage_bytes: null },
    },
  })
})

it('offers the actions that fit running temporary access and shows its history', async () => {
  mount({ ...base, access_type: 'complimentary', current_is_complimentary: true, history: [record] })
  expect(await screen.findByTestId('free-access-revoke')).toBeEnabled()
  expect(screen.queryByTestId('free-access-grant')).toBeNull()
  for (const action of ['extend', 'manage', 'convert', 'revoke']) expect(screen.getByTestId(`free-access-${action}`)).toBeEnabled()
  expect(screen.getByTestId('free-access-history')).toHaveTextContent('Pilot')
  expect(screen.getByTestId('free-access-history')).toHaveTextContent('Asha')
})

it('cannot extend lifetime access, and gives support staff no actions', async () => {
  mount({ ...base, access_type: 'lifetime', current_is_complimentary: true, history: [{ ...record, lifetime: true, ends_at: null }] })
  expect(await screen.findByTestId('free-access-revoke')).toBeEnabled()
  expect(screen.queryByTestId('free-access-extend')).toBeNull()
  cleanup()
  mount({ ...base, access_type: 'none', current_is_complimentary: false, history: [] }, 'support')
  expect(await screen.findByText(en.freeAccess.summaryNone)).toBeVisible()
  expect(screen.queryByTestId('free-access-grant')).toBeNull()
})

it('reads blank limits as unlimited and refuses what the server would refuse', () => {
  expect(parseLimits({ vehicles: '3', drivers: '', users: '', storage_bytes: '2' }))
    .toEqual({ vehicles: 3, drivers: null, users: null, storage_bytes: 2 * MB })
  expect(parseLimits({ ...limitText(null), users: '0' })).toBeNull()
  expect(parseLimits({ ...limitText(null), vehicles: '-1' })).toBeNull()
  expect(limitText({ vehicles: 0, storage_bytes: MB })).toMatchObject({ vehicles: '0', drivers: '', storage_bytes: '1' })
})

it('shows a past end date as a field error and sends nothing', async () => {
  const calls = mount({ ...base, access_type: 'none', current_is_complimentary: false, history: [] })
  fireEvent.click(await screen.findByTestId('free-access-grant'))
  fireEvent.change(screen.getByTestId('free-access-duration'), { target: { value: 'date' } })
  fireEvent.change(screen.getByTestId('free-access-reason'), { target: { value: 'Pilot' } })
  fireEvent.change(screen.getByTestId('free-access-date'), { target: { value: '2020-01-01' } })
  expect(screen.getByText(en.freeAccess.pastDate)).toBeVisible()
  expect(screen.getByTestId('free-access-date')).toHaveAttribute('aria-invalid', 'true')
  expect(screen.getByTestId('free-access-confirm')).toBeDisabled()
  fireEvent.change(screen.getByTestId('free-access-date'), { target: { value: '2037-01-01' } })
  expect(screen.queryByText(en.freeAccess.pastDate)).toBeNull()
  expect(screen.getByTestId('free-access-confirm')).toBeEnabled()
  expect(calls.some((call) => call.method === 'POST')).toBe(false)
})
