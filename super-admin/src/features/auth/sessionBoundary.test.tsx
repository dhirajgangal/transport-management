import { QueryClientProvider } from '@tanstack/react-query'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { apiFetch } from '@/api/client'
import { RequirePlatform } from '@/app/RequirePlatform'
import { LoginPage } from './LoginPage'
import { endSession, queryClient, startSession, useSessionLock } from './sessionBoundary'

beforeEach(() => {
  startSession()
  queryClient.setQueryData(['platform-session'], { mfa_satisfied: true, user: { is_platform_admin: true } })
  queryClient.setQueryData(['platform-billing', 7], { private: true })
})
afterEach(() => { cleanup(); vi.unstubAllGlobals(); startSession() })

function mount() {
  return render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={['/']}>
    <Routes><Route element={<RequirePlatform />}><Route index element={<div>Private billing</div>} /></Route>
    <Route path="/login" element={<LoginPage />} /></Routes>
  </MemoryRouter></QueryClientProvider>)
}

it.each([401, 419])('locks the shell and clears data on a protected HTTP %i', async (status) => {
  vi.stubGlobal('fetch', vi.fn((url: string) => url.endsWith('/billing') ?
    Promise.resolve(Response.json({}, { status })) : new Promise<Response>(() => {})))
  mount()
  expect(screen.getByText('Private billing')).toBeVisible()
  await act(async () => { await expect(apiFetch('/api/v1/platform/saas/companies/7/billing')).rejects.toThrow() })
  expect(screen.queryByText('Private billing')).toBeNull()
  expect(queryClient.getQueryCache().getAll()).toHaveLength(0)
  expect(queryClient.getMutationCache().getAll()).toHaveLength(0)
})

it('locks before logout settles, stays locked on remount, and offers server-side retry', async () => {
  let confirmed = false
  vi.stubGlobal('fetch', vi.fn((url: string) => Promise.resolve(url.endsWith('/logout')
    ? Response.json({ success: true, data: { logged_out: confirmed } })
    : new Response(null, { status: 204 }))))
  const view = mount()
  let reject!: (error: Error) => void
  act(() => { void endSession(() => new Promise<void>((_, fail) => { reject = fail })) })
  expect(screen.queryByText('Private billing')).toBeNull()
  expect(queryClient.getQueryData(['platform-billing', 7])).toBeUndefined()
  await act(async () => reject(new Error('offline')))
  view.unmount()
  mount()
  expect(await screen.findByRole('alert')).toHaveTextContent('Sign-out could not be confirmed')
  fireEvent.click(screen.getByRole('button', { name: 'Retry' }))
  await screen.findByRole('alert')
  expect(useSessionLock.getState().lock).toBe('logout-failed')
  confirmed = true
  fireEvent.click(screen.getByRole('button', { name: 'Retry' }))
  await waitFor(() => expect(useSessionLock.getState().lock).toBe('signed-out'))
  expect(fetch).toHaveBeenCalledWith(expect.stringContaining('/logout'), expect.objectContaining({ method: 'POST' }))
  expect(queryClient.getQueryData(['platform-session'])).toBeUndefined()
})

it('discards a late response from the previous identity after sign-in', async () => {
  let release!: (response: Response) => void
  vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>((resolve) => { release = resolve })))
  const previousRead = apiFetch('/api/v1/platform/companies')
  await endSession(() => Promise.resolve())
  startSession()
  release(Response.json({ data: { companies: ['previous identity'] } }))
  await expect(previousRead).rejects.toMatchObject({ name: 'AbortError' })
  expect(queryClient.getQueryData(['platform-billing', 7])).toBeUndefined()
})
