import type { components } from '@transportpro/api-contract'
import { apiFetch } from '@/api/client'

export type AccessType = components['schemas']['SubscriptionAccessType']
export type ComplimentaryOverview = components['schemas']['ComplimentaryOverviewResponse']['data']
export type ComplimentaryRecord = ComplimentaryOverview['history'][number]
export type GrantRequest = components['schemas']['ComplimentaryGrantRequest']
export type ExtendRequest = components['schemas']['ComplimentaryExtendRequest']
export type EntitlementsRequest = components['schemas']['ComplimentaryEntitlementsRequest']
export type ConvertRequest = components['schemas']['ComplimentaryConvertRequest']
export type LimitsInput = components['schemas']['ComplimentaryLimitsInput']

/** The company filter values the API accepts. */
export const ACCESS_FILTERS = ['paid', 'trial', 'complimentary', 'lifetime', 'expired', 'suspended'] as const

const base = (companyId: number) => `/api/v1/platform/saas/companies/${companyId}/complimentary`
type ActionResponse = components['schemas']['ComplimentaryActionResponse']

export function showComplimentary(companyId: number, signal?: AbortSignal) {
  return apiFetch<components['schemas']['ComplimentaryOverviewResponse']>(base(companyId), { signal })
}

export function grantFreeAccess(companyId: number, body: GrantRequest) {
  return apiFetch<ActionResponse>(base(companyId), { method: 'POST', json: body })
}

export function updateFreeAccess(companyId: number, body: EntitlementsRequest) {
  return apiFetch<ActionResponse>(base(companyId), { method: 'PATCH', json: body })
}

export function extendFreeAccess(companyId: number, body: ExtendRequest) {
  return apiFetch<ActionResponse>(`${base(companyId)}/extend`, { method: 'POST', json: body })
}

export function revokeFreeAccess(companyId: number, reason: string) {
  return apiFetch<ActionResponse>(`${base(companyId)}/revoke`, { method: 'POST', json: { reason } })
}

export function convertFreeToPaid(companyId: number, body: ConvertRequest) {
  return apiFetch<ActionResponse>(`${base(companyId)}/convert-to-paid`, { method: 'POST', json: body })
}
