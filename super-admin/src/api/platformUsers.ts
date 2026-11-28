import { apiFetch, ensureCsrf } from '@/api/client'

export type PlatformRoleName = 'super_admin' | 'support'
export type Meta = { current_page: number; per_page: number; total: number; last_page: number }
type Envelope<T> = { success: true; data: T; meta?: Meta }

export type PlatformUserRow = {
  id: number
  name: string
  email: string | null
  platform_role: PlatformRoleName | null
  status: 'active' | 'inactive'
  mfa_enabled: boolean
  last_login_at: string | null
  last_seen_at: string | null
  active_sessions: number
}

export type InvitationRow = {
  id: number
  name: string
  email: string
  platform_role: PlatformRoleName
  state: 'pending' | 'accepted' | 'revoked' | 'expired'
  expires_at: string
  last_sent_at: string
  invited_by_name: string | null
}

export type MailDelivery = { mailer: string; real_delivery: boolean; available: boolean }

export type SessionRow = {
  id: string
  reference: string
  user: { id: number; name: string; email: string | null; platform_role: PlatformRoleName | null }
  ip_address: string | null
  user_agent: string | null
  last_activity_at: string
  mfa_verified: boolean
  current: boolean
}

function query(params: Record<string, string | number | undefined>) {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') search.set(key, String(value))
  }
  const text = search.toString()
  return text ? `?${text}` : ''
}

export function listPlatformUsers(input: { page: number; search?: string; status?: string; role?: string }, signal?: AbortSignal) {
  return apiFetch<Envelope<{ users: PlatformUserRow[] }>>(`/api/v1/platform/users${query(input)}`, { signal })
}

export function setPlatformUserActive(userId: number, active: boolean) {
  return apiFetch(`/api/v1/platform/users/${userId}/${active ? 'activate' : 'deactivate'}`, { method: 'POST' })
}

export function listInvitations(page: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ invitations: InvitationRow[]; delivery: MailDelivery; expires_after_hours: number }>>(`/api/v1/platform/invitations${query({ page })}`, { signal })
}

export function createInvitation(input: { name: string; email: string; platform_role: PlatformRoleName }) {
  return apiFetch<Envelope<{ invitation: InvitationRow; delivery: MailDelivery }>>('/api/v1/platform/invitations', { method: 'POST', json: input })
}

export function changeInvitation(id: number, action: 'resend' | 'revoke') {
  return apiFetch<Envelope<{ invitation: InvitationRow; delivery: MailDelivery }>>(`/api/v1/platform/invitations/${id}/${action}`, { method: 'POST' })
}

export function listSessions(input: { page: number; user_id?: number }, signal?: AbortSignal) {
  return apiFetch<Envelope<{ sessions: SessionRow[] }>>(`/api/v1/platform/sessions${query(input)}`, { signal })
}

export function revokeSession(userId: number, sessionId: string) {
  return apiFetch<Envelope<{ signed_out: boolean }>>(`/api/v1/platform/users/${userId}/sessions/${sessionId}/revoke`, { method: 'POST' })
}

export function revokeAllSessions(userId: number) {
  return apiFetch<Envelope<{ signed_out: boolean }>>(`/api/v1/platform/users/${userId}/sessions/revoke`, { method: 'POST' })
}

export async function inspectInvitation(token: string, signal?: AbortSignal) {
  await ensureCsrf()
  const body = await apiFetch<Envelope<{ invitation: { name: string; email: string; platform_role: PlatformRoleName; expires_at: string } }>>('/api/v1/auth/platform/invitations/inspect', { method: 'POST', json: { token }, signal })
  return body.data.invitation
}

export async function acceptInvitation(input: { token: string; password: string; password_confirmation: string }) {
  await ensureCsrf()
  await apiFetch('/api/v1/auth/platform/invitations/accept', { method: 'POST', json: input })
}

export function changeRole(userId: number, platform_role: PlatformRoleName) {
  return apiFetch(`/api/v1/platform/users/${userId}/role`, { method: 'PATCH', json: { platform_role } })
}

export function resetUserMfa(userId: number, stepUp: { password: string; code: string }) {
  return apiFetch(`/api/v1/platform/users/${userId}/mfa/reset`, { method: 'POST', json: stepUp })
}

export type CapabilityAccess = 'manage' | 'view' | 'own' | 'denied'

export function listRoles(signal?: AbortSignal) {
  return apiFetch<Envelope<{ roles: { code: PlatformRoleName; active_users: number }[]; capabilities: { code: string; access: Record<PlatformRoleName, CapabilityAccess> }[] }>>('/api/v1/platform/roles', { signal })
}
