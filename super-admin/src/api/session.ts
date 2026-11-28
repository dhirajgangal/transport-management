import { apiFetch, ensureCsrf } from '@/api/client'
import { ApiRequestError } from '@/api/errors'
import type {
  MfaEnabledResponse,
  MfaSatisfiedResponse,
  MfaSetupResponse,
  PlatformLoginResponse,
  PlatformLogoutResponse,
  PlatformSessionResponse,
  PreferencesResponse,
  User,
} from '@/api/types'

export async function fetchSession(signal?: AbortSignal): Promise<PlatformSessionResponse['data'] | null> {
  await ensureCsrf()
  try {
    const body = await apiFetch<PlatformSessionResponse>('/api/v1/auth/platform/session', { signal })
    return body.data
  } catch (error) {
    if (error instanceof ApiRequestError && error.status === 401) return null
    throw error
  }
}

export async function login(loginName: string, password: string): Promise<PlatformLoginResponse['data']> {
  await ensureCsrf()
  const body = await apiFetch<PlatformLoginResponse>('/api/v1/auth/platform/login', {
    method: 'POST',
    json: { login: loginName, password },
  })
  return body.data
}

export async function logout(): Promise<void> {
  await ensureCsrf()
  const result = await apiFetch<PlatformLogoutResponse>('/api/v1/auth/platform/logout', { method: 'POST' })
  if (result?.success !== true || result.data?.logged_out !== true) throw new Error('Logout was not confirmed')
}

export async function verifyMfa(code: string): Promise<MfaSatisfiedResponse['data']> {
  const body = await apiFetch<MfaSatisfiedResponse>('/api/v1/auth/platform/mfa/verify', {
    method: 'POST',
    json: { code },
  })
  return body.data
}

export async function setupMfa(): Promise<MfaSetupResponse['data']> {
  const body = await apiFetch<MfaSetupResponse>('/api/v1/auth/platform/mfa/setup', { method: 'POST' })
  return body.data
}

export async function confirmMfa(code: string): Promise<MfaEnabledResponse['data']> {
  const body = await apiFetch<MfaEnabledResponse>('/api/v1/auth/platform/mfa/confirm', {
    method: 'POST',
    json: { code },
  })
  return body.data
}

export async function updatePreferences(input: {
  locale?: User['locale']
  preferred_theme?: User['preferred_theme']
}): Promise<User> {
  const body = await apiFetch<PreferencesResponse>('/api/v1/me/preferences', {
    method: 'PATCH',
    json: input,
  })
  return body.data.user
}
