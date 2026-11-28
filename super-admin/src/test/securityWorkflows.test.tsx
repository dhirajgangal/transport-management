import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, it, vi } from 'vitest'
import { MfaPage } from '@/features/auth/MfaPage'
import { useSessionLock } from '@/features/auth/sessionBoundary'
import { AuthenticatorActions, PasswordForm } from '@/features/profile/SecurityActions'
import { i18n } from '@/i18n'
import { en } from '@/i18n/locales/en'
import { gu } from '@/i18n/locales/gu'
import { hi } from '@/i18n/locales/hi'

type Call = { url: string; method: string; body: unknown }
const codes = Array.from({ length: 10 }, (_, index) => `AAAA-BBBB-CCCC-DDD${index}`)

function stub(respond: (call: Call) => Response) {
  const calls: Call[] = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const call = { url, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null }
    calls.push(call)
    return respond(call)
  }))
  return calls
}

function mount(element: React.ReactElement, enrolled = true, session?: unknown) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  client.setQueryDefaults(['platform-session'], { staleTime: Infinity })
  client.setQueryData(['platform-session'], session !== undefined ? session : { mfa_satisfied: false, user: { id: 1, is_platform_admin: true, platform_role: 'super_admin', mfa_enabled: enrolled } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/mfa']}>
    <Routes><Route path="/mfa" element={element} /><Route path="/" element={<p>signed in</p>} /><Route path="/login" element={<p>login screen</p>} /></Routes>
  </MemoryRouter></QueryClientProvider>)
  return client
}

afterEach(async () => {
  cleanup()
  vi.unstubAllGlobals()
  useSessionLock.setState({ lock: null })
  await i18n.changeLanguage('en')
})

it('shows recovery codes once after setup, waits for acknowledgement and keeps no copy in the query caches', async () => {
  stub((call) => call.url.endsWith('/setup')
    ? Response.json({ data: { secret: 'S'.repeat(32), otpauth_url: 'otpauth://x' } })
    : call.url.endsWith('/confirm') ? Response.json({ data: { mfa_enabled: true, recovery_codes: codes } }) : Response.json({ data: {} }))
  const client = mount(<MfaPage />, false)
  fireEvent.click(screen.getByRole('button', { name: en.auth.setupMfa }))
  expect(await screen.findByTestId('manual-key')).toHaveTextContent(Array(8).fill('SSSS').join(' '))
  expect(screen.getByTestId('authenticator-qr').querySelector('path')?.getAttribute('d')?.length).toBeGreaterThan(1000)
  const confirm = screen.getByRole('button', { name: en.auth.mfaSubmit })
  const field = screen.getByLabelText(en.security.sixDigit)
  fireEvent.change(field, { target: { value: '12 34a5' } })
  expect(field).toHaveValue('12345')
  expect(confirm).toBeDisabled()
  fireEvent.change(field, { target: { value: '123 4567' } })
  expect(field).toHaveValue('123456')
  fireEvent.click(screen.getByRole('button', { name: en.auth.mfaSubmit }))
  expect(await screen.findByTestId('recovery-codes')).toHaveTextContent(codes[9])
  expect(screen.queryByText('signed in')).toBeNull()
  await waitFor(() => expect(JSON.stringify(client.getMutationCache().getAll().map((mutation) => mutation.state.data ?? null))).not.toContain(codes[0]))
  expect(JSON.stringify(client.getQueryCache().getAll().map((query) => query.state.data ?? null))).not.toContain(codes[0])
  fireEvent.click(screen.getByRole('button', { name: en.security.codesSaved }))
  expect(screen.queryByText(codes[0])).toBeNull()
})

it('sends a recovery code to its own endpoint and never offers setup to an enrolled account', async () => {
  const calls = stub(() => Response.json({ success: false, error: { code: 'recovery_code_invalid', message: 'server' } }, { status: 422 }))
  mount(<MfaPage />)
  expect(screen.queryByRole('button', { name: en.auth.setupMfa })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: en.security.useRecovery }))
  fireEvent.change(screen.getByLabelText(en.security.recoveryCode), { target: { value: 'AAAA-BBBB-CCCC-DDDD' } })
  fireEvent.click(screen.getByRole('button', { name: en.auth.mfaSubmit }))
  expect(await screen.findByText(en.errors.codes.recovery_code_invalid)).toBeVisible()
  expect(calls.at(-1)).toMatchObject({ url: '/api/v1/auth/platform/mfa/recovery', body: { recovery_code: 'AAAA-BBBB-CCCC-DDDD' } })
})

it('asks for the password and code again before issuing new codes', async () => {
  const calls = stub((call) => call.method === 'POST'
    ? Response.json({ data: { recovery_codes: codes } })
    : Response.json({ data: { remaining: 3, total: 10, generated_at: null } }))
  mount(<AuthenticatorActions />)
  expect(await screen.findByText('3 of 10 recovery codes unused')).toBeVisible()
  fireEvent.click(screen.getByRole('button', { name: en.security.regenerate }))
  const confirm = screen.getByRole('button', { name: en.saas.confirm })
  expect(confirm).toBeDisabled()
  fireEvent.change(screen.getByLabelText(en.security.yourPassword), { target: { value: 'Password-1234' } })
  fireEvent.change(screen.getByLabelText(en.security.authenticatorCode), { target: { value: '123456' } })
  fireEvent.click(confirm)
  expect(await screen.findByTestId('recovery-codes')).toHaveTextContent(codes[0])
  expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ password: 'Password-1234', code: '123456' })
})

it('requires twelve characters for a new platform password and translates the new strings', () => {
  stub(() => Response.json({}))
  mount(<PasswordForm onClose={() => undefined} />)
  const submit = screen.getByRole('button', { name: en.security.changePassword })
  fireEvent.change(screen.getByLabelText(en.security.currentPassword), { target: { value: 'old' } })
  for (const [value, allowed] of [['Eleven-char', false], ['Twelve-chars', true]] as const) {
    fireEvent.change(screen.getByLabelText(en.security.newPassword), { target: { value } })
    fireEvent.change(screen.getByLabelText(en.team.accept.confirm), { target: { value } })
    expect(submit.hasAttribute('disabled')).toBe(!allowed)
  }
  const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, child]) => typeof child === 'object' ? keys(child, `${prefix}${key}.`) : [prefix + key])
  for (const locale of [hi, gu]) {
    expect(keys(locale.security).sort()).toEqual(keys(en.security).sort())
    expect(Object.keys(locale.errors.codes).sort()).toEqual(Object.keys(en.errors.codes).sort())
  }
})

it('explains a failed setup request with its cause and status', async () => {
  for (const [response, text] of [
    [() => Response.json({ success: false, error: { code: 'database_not_migrated', message: 'server' } }, { status: 503 }), `${en.errors.codes.database_not_migrated} (HTTP 503)`],
    [() => Response.json({ message: 'Server Error' }, { status: 500 }), `${en.errors.codes.server_error} (HTTP 500)`],
    [() => Response.json({ message: 'Too Many Attempts.' }, { status: 429 }), en.errors.codes.too_many_requests],
    [() => { throw new TypeError('Failed to fetch') }, en.errors.codes.network_error],
  ] as const) {
    stub(response)
    mount(<MfaPage />, false)
    fireEvent.click(screen.getByRole('button', { name: en.auth.setupMfa }))
    expect(await screen.findByText(text)).toBeVisible()
    expect(screen.queryByTestId('authenticator-qr')).toBeNull()
    cleanup()
  }
})

it('leaves the MFA screen when there is no session or MFA is already passed', async () => {
  stub(() => Response.json({}))
  mount(<MfaPage />, false, null)
  expect(await screen.findByText('login screen')).toBeVisible()
  cleanup()
  mount(<MfaPage />, true, { mfa_satisfied: true, user: { id: 1, mfa_enabled: true } })
  expect(await screen.findByText('signed in')).toBeVisible()
})
