import { apiFetch } from '@/api/client'
import type { HealthSuccessResponse } from '@/api/types'

export function fetchHealth(signal?: AbortSignal): Promise<HealthSuccessResponse> {
  return apiFetch<HealthSuccessResponse>('/api/v1/health', { signal })
}
