import { apiFetch } from '@/api/client'
import type { CompanyEnvelope, CompanyListResponse, PlatformCreateCompanyRequest } from '@/api/types'

export async function listCompanies(query: { page: number; perPage: number; search?: string; status?: string; access?: string }, signal?: AbortSignal): Promise<CompanyListResponse> {
  const params = new URLSearchParams({ page: String(query.page), per_page: String(query.perPage) })
  const search = query.search?.trim()
  if (search) params.set('search', search)
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.access && query.access !== 'all') params.set('access', query.access)
  return apiFetch<CompanyListResponse>(`/api/v1/platform/companies?${params.toString()}`, { signal })
}

export async function showCompany(id: number, signal?: AbortSignal): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>(`/api/v1/platform/companies/${id}`, { signal })
  return body.data.company
}

export async function createCompany(input: PlatformCreateCompanyRequest): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>('/api/v1/platform/companies', {
    method: 'POST',
    json: input,
  })
  return body.data.company
}

export async function updateCompany(id: number, input: {
  name?: string
  legal_name?: string | null
  locale?: 'en' | 'hi' | 'gu'
  timezone?: string
  city?: string | null
  address?: string | null
  contact_name?: string | null
  contact_email?: string | null
  contact_mobile?: string | null
}): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>(`/api/v1/platform/companies/${id}`, {
    method: 'PATCH',
    json: input,
  })
  return body.data.company
}

export async function suspendCompany(id: number, reason: string | null): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>(`/api/v1/platform/companies/${id}/suspend`, {
    method: 'POST',
    json: { reason },
  })
  return body.data.company
}

export async function reactivateCompany(id: number): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>(`/api/v1/platform/companies/${id}/reactivate`, { method: 'POST' })
  return body.data.company
}

export async function activateCompany(id: number): Promise<CompanyEnvelope['data']['company']> {
  const body = await apiFetch<CompanyEnvelope>(`/api/v1/platform/companies/${id}/activate`, { method: 'POST' })
  return body.data.company
}
