import { apiFetch, ensureCsrf } from '@/api/client'
import { ApiRequestError } from '@/api/errors'
import type {
  MfaSatisfiedResponse,
  MfaSetupResponse,
  PlatformLoginResponse,
  PlatformLogoutResponse,
  PlatformSessionResponse,
  PreferencesResponse,
  User,
} from '@/api/types'

export type StepUp = { password: string; code: string }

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

/** Replacing an enrolled authenticator also needs the password and a current or recovery code. */
export async function setupMfa(stepUp?: StepUp): Promise<MfaSetupResponse['data']> {
  const body = await apiFetch<MfaSetupResponse>('/api/v1/auth/platform/mfa/setup', { method: 'POST', json: stepUp })
  return body.data
}

/** Returns the new recovery codes. They are never available again. */
export async function confirmMfa(code: string): Promise<{ mfa_enabled: boolean; recovery_codes: string[] }> {
  const body = await apiFetch<{ data: { mfa_enabled: boolean; recovery_codes: string[] } }>('/api/v1/auth/platform/mfa/confirm', {
    method: 'POST',
    json: { code },
  })
  return body.data
}

export async function recoverMfa(recoveryCode: string): Promise<void> {
  await apiFetch('/api/v1/auth/platform/mfa/recovery', { method: 'POST', json: { recovery_code: recoveryCode } })
}

export async function recoveryStatus(signal?: AbortSignal): Promise<{ remaining: number; total: number; generated_at: string | null }> {
  const body = await apiFetch<{ data: { remaining: number; total: number; generated_at: string | null } }>('/api/v1/auth/platform/mfa/recovery-codes', { signal })
  return body.data
}

export async function regenerateRecoveryCodes(stepUp: StepUp): Promise<string[]> {
  const body = await apiFetch<{ data: { recovery_codes: string[] } }>('/api/v1/auth/platform/mfa/recovery-codes', { method: 'POST', json: stepUp })
  return body.data.recovery_codes
}

export async function changePassword(input: { current_password: string; password: string; password_confirmation: string }): Promise<void> {
  await apiFetch('/api/v1/me/password', { method: 'POST', json: input })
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
