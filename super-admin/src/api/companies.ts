import { apiFetch } from '@/api/client'
import type { CompanyEnvelope, CompanyListResponse, PlatformCreateCompanyRequest } from '@/api/types'

export async function listCompanies(page: number, perPage: number, signal?: AbortSignal): Promise<CompanyListResponse> {
  const query = new URLSearchParams({ page: String(page), per_page: String(perPage) })
  return apiFetch<CompanyListResponse>(`/api/v1/platform/companies?${query.toString()}`, { signal })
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
