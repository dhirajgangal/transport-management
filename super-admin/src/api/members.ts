import type { components, paths } from '@transportpro/api-contract'
import { apiFetch } from '@/api/client'

export type Member = components['schemas']['CompanyMemberAccess']
export type MemberDetail = NonNullable<paths['/platform/companies/{company}/members/{membership}']['get']['responses'][200]['content']['application/json']['data']>

/** What every change to a person's sign-in carries: why, and the operator proving it is them. */
export type Confirmation = { reason: string; password: string; code?: string; confirm: true }

const base = (companyId: number) => `/api/v1/platform/companies/${companyId}/members`

export function listMembers(companyId: number, signal?: AbortSignal) {
  return apiFetch<{ data: { members: Member[] } }>(base(companyId), { signal })
}

export function showMember(companyId: number, membershipId: number, signal?: AbortSignal) {
  return apiFetch<{ data: MemberDetail }>(`${base(companyId)}/${membershipId}`, { signal })
}

export function issueTemporaryPin(companyId: number, membershipId: number, body: Confirmation & { mobile: string; generate: boolean; pin?: string; pin_confirmation?: string }) {
  return apiFetch<{ data: { pin: string | null; expires_at: string; mobile: string; sessions_revoked: number } }>(`${base(companyId)}/${membershipId}/temporary-pin`, { method: 'POST', json: body })
}

export function setMemberLogin(companyId: number, membershipId: number, body: Confirmation & { enabled: boolean }) {
  return apiFetch<{ data: { sessions_revoked: number } }>(`${base(companyId)}/${membershipId}/login`, { method: 'POST', json: body })
}

export function revokeMemberSessions(companyId: number, membershipId: number, body: Confirmation) {
  return apiFetch<{ data: { sessions_revoked: number } }>(`${base(companyId)}/${membershipId}/sessions/revoke`, { method: 'POST', json: body })
}
