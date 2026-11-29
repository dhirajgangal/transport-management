import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { seedPlatformSession } from '@/test/session'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { PlanDetailPage } from './PlanDetailPage'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

it('sends one version POST when save is clicked twice and allows another after failure', async () => {
  const plans = { data: { plans: [{ id: 1, code: 'STARTER', name: 'Starter', status: 'active', description: null, versions: [] }] } }
  let finish!: (value: Response) => void
  const write = vi.fn(() => new Promise<Response>((resolve) => { finish = resolve }))
  vi.stubGlobal('fetch', vi.fn((url: string) => url.endsWith('/versions') ? write() :
    Promise.resolve(Response.json(url.endsWith('/plans') ? plans : { data: { features: [] } }))))
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  seedPlatformSession(client)
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/plans/1']}>
    <Routes><Route path="/plans/:planId" element={<PlanDetailPage />} /></Routes>
  </MemoryRouter></QueryClientProvider>)
  const save = await screen.findByTestId('save-plan')
  act(() => { save.click(); save.click() })
  await waitFor(() => expect(save).toBeDisabled())
  expect(write).toHaveBeenCalledTimes(1)
  finish(Response.json({ message: 'Check the highlighted fields.', errors: { name: ['Name is required.'] } }, { status: 422 }))
  await waitFor(() => expect(save).toBeEnabled())
  fireEvent.click(save)
  await waitFor(() => expect(write).toHaveBeenCalledTimes(2))
  finish(Response.json({ data: {} }))
  await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('Plan saved.'))
})
