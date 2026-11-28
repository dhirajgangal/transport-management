import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { RequirePlatform } from '@/app/RequirePlatform'
import { AcceptInvitationPage } from '@/features/auth/AcceptInvitationPage'
import { useSessionLock } from '@/features/auth/sessionBoundary'
import { deviceName } from '@/features/users/device'
import { InviteUserPage } from '@/features/users/InviteUserPage'
import { PlatformUsersPage } from '@/features/users/PlatformUsersPage'
import { i18n } from '@/i18n'
import { en } from '@/i18n/locales/en'
import { gu } from '@/i18n/locales/gu'
import { hi } from '@/i18n/locales/hi'
import { seedPlatformSession } from '@/test/session'

type Call = { url: string; method: string; body: unknown }

function stub(respond: (call: Call) => Response) {
  const calls: Call[] = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const call = { url, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null }
    calls.push(call)
    return respond(call)
  }))
  return calls
}

function mount(element: React.ReactElement, path: string, role: 'super_admin' | 'support' | null = 'super_admin') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  seedPlatformSession(client, role)
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}>
    <Routes><Route path={path.split('#')[0]} element={element} /></Routes>
  </MemoryRouter></QueryClientProvider>)
}

afterEach(async () => {
  cleanup()
  vi.unstubAllGlobals()
  useSessionLock.setState({ lock: null })
  await i18n.changeLanguage('en')
})

const meta = { current_page: 1, per_page: 25, total: 0, last_page: 1 }
const delivery = { mailer: 'log', real_delivery: false, available: true }
const invitations = () => Response.json({ success: true, data: { invitations: [], delivery, expires_after_hours: 72 }, meta })

it('shows support a restricted notice and requests no platform user data', () => {
  const calls = stub(() => invitations())
  mount(<PlatformUsersPage />, '/users', 'support')
  expect(screen.getByTestId('super-admin-only')).toBeVisible()
  expect(calls).toHaveLength(0)
})

it('states test mail delivery and the 72-hour expiry, defaults to support and sends one invitation per submission', async () => {
  const calls = stub((call) => call.method === 'POST'
    ? Response.json({ success: false, error: { code: 'invitation_pending', message: 'server text' } }, { status: 409 })
    : invitations())
  mount(<InviteUserPage />, '/users/invite')
  expect(await screen.findByText(en.team.mailTest)).toBeVisible()
  expect(screen.getByDisplayValue('72 hours')).toBeVisible()
  expect(screen.queryByLabelText(/password/i)).toBeNull()
  const send = screen.getByRole('button', { name: en.team.send })
  expect(send).toBeDisabled()
  fireEvent.change(screen.getByLabelText(en.team.name), { target: { value: ' New Person ' } })
  fireEvent.change(screen.getByLabelText(en.team.email), { target: { value: 'new@example.test' } })
  fireEvent.click(send)
  fireEvent.click(send)
  expect(await screen.findByRole('alert')).toHaveTextContent(en.errors.codes.invitation_pending)
  const posts = calls.filter((call) => call.method === 'POST')
  expect(posts).toHaveLength(1)
  expect(posts[0].body).toEqual({ name: 'New Person', email: 'new@example.test', platform_role: 'support' })
})

it('accepts an invitation with the token in the body and never in a request URL', async () => {
  const token = 'a'.repeat(64)
  const calls = stub((call) => {
    if (call.url.endsWith('/inspect')) return Response.json({ success: true, data: { invitation: { name: 'New Person', email: 'new@example.test', platform_role: 'support', expires_at: '2026-12-01T00:00:00Z' } } })
    if (call.url.endsWith('/accept')) return Response.json({ success: true, data: { email: 'new@example.test', mfa_setup_required: true } }, { status: 201 })
    return new Response(null, { status: 204 })
  })
  mount(<AcceptInvitationPage />, `/accept-invitation#token=${token}`)
  const submit = await screen.findByRole('button', { name: en.team.accept.submit })
  fireEvent.change(screen.getByLabelText(en.team.accept.password), { target: { value: 'A-new-password-1' } })
  fireEvent.change(screen.getByLabelText(en.team.accept.confirm), { target: { value: 'different-one' } })
  expect(submit).toBeDisabled()
  fireEvent.change(screen.getByLabelText(en.team.accept.confirm), { target: { value: 'A-new-password-1' } })
  fireEvent.click(submit)
  expect(await screen.findByText(en.team.accept.done)).toBeVisible()
  expect(calls.every((call) => !call.url.includes(token))).toBe(true)
  expect(calls.find((call) => call.url.endsWith('/accept'))?.body).toMatchObject({ token })
})

it('sends a platform account without satisfied MFA to the MFA screen', async () => {
  const client = new QueryClient()
  seedPlatformSession(client)
  client.setQueryData(['platform-session'], { mfa_satisfied: false, mfa_setup_required: true, user: { id: 1, is_platform_admin: true, platform_role: 'super_admin', mfa_enabled: false } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/']}>
    <Routes>
      <Route path="/" element={<RequirePlatform />}><Route index element={<p>protected</p>} /></Route>
      <Route path="/mfa" element={<p>mfa screen</p>} />
    </Routes>
  </MemoryRouter></QueryClientProvider>)
  await waitFor(() => expect(screen.getByText('mfa screen')).toBeVisible())
  expect(screen.queryByText('protected')).toBeNull()
})

it('names devices in the right order and translates every new string in all three languages', () => {
  expect(deviceName('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/130 Safari/537.36 Edg/130')).toBe('Edge · Windows')
  expect(deviceName('Mozilla/5.0 (iPhone; CPU iPhone OS 18 like Mac OS X) Version/18 Safari/604.1')).toBe('Safari · iOS')
  expect(deviceName('curl/8')).toBeNull()
  const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, child]) => typeof child === 'object' ? keys(child, `${prefix}${key}.`) : [prefix + key])
  for (const locale of [hi, gu]) {
    expect(keys(locale.team)).toEqual(keys(en.team))
    expect(keys(locale.roles)).toEqual(keys(en.roles))
    expect(Object.keys(locale.errors.codes).sort()).toEqual(Object.keys(en.errors.codes).sort())
  }
})
