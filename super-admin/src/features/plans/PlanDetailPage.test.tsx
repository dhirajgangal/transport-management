import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { seedPlatformSession } from '@/test/session'
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { PlanDetailPage } from './PlanDetailPage'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

it('sends one immutable version POST for same-tick confirmations and unlocks after failure', async () => {
  const plans = { data: { plans: [{ id: 1, name: 'Starter', status: 'active', versions: [] }] } }
  let finish!: (value: Response) => void
  const write = vi.fn(() => new Promise<Response>((resolve) => { finish = resolve }))
  vi.stubGlobal('fetch', vi.fn((url: string) => url.endsWith('/versions') ? write() :
    Promise.resolve(Response.json(url.endsWith('/plans') ? plans : { data: { features: [] } }))))
  const client = new QueryClient()
  seedPlatformSession(client)
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/plans/1']}>
    <Routes><Route path="/plans/:planId" element={<PlanDetailPage />} /></Routes>
  </MemoryRouter></QueryClientProvider>)
  fireEvent.click(await screen.findByTestId('save-version'))
  const confirm = within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirm' })
  act(() => { confirm.click(); confirm.click() })
  await waitFor(() => expect(confirm).toBeDisabled())
  expect(write).toHaveBeenCalledTimes(1)
  finish(Response.json({}, { status: 422 }))
  await waitFor(() => expect(confirm).toBeEnabled())
  fireEvent.click(confirm)
  await waitFor(() => expect(write).toHaveBeenCalledTimes(2))
  finish(Response.json({ data: {} }))
  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
})
