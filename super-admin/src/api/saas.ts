import { apiFetch } from '@/api/client'
import type {
  SaasCreatePlanRequest,
  SaasFeatureListResponse,
  SaasPlanEnvelope,
  SaasPlanListResponse,
  SaasPlanVersionEnvelope,
  SaasPlanVersionInput,
} from '@/api/types'

export function listPlans(signal?: AbortSignal) {
  return apiFetch<SaasPlanListResponse>('/api/v1/platform/saas/plans', { signal })
}

export function createPlan(body: SaasCreatePlanRequest) {
  return apiFetch<SaasPlanEnvelope>('/api/v1/platform/saas/plans', { method: 'POST', json: body })
}

export function updatePlan(planId: number, body: { name?: string; description?: string | null; status?: 'active' | 'archived'; sort_order?: number | null }) {
  return apiFetch<SaasPlanEnvelope>(`/api/v1/platform/saas/plans/${planId}`, { method: 'PATCH', json: body })
}

export function createPlanVersion(planId: number, body: SaasPlanVersionInput) {
  return apiFetch<SaasPlanVersionEnvelope>(`/api/v1/platform/saas/plans/${planId}/versions`, {
    method: 'POST',
    json: body,
  })
}

export function listFeatures(signal?: AbortSignal) {
  return apiFetch<SaasFeatureListResponse>('/api/v1/platform/saas/features', { signal })
}
