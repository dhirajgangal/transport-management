import { parseApiError } from '@/api/errors'

const base = import.meta.env.VITE_API_BASE_URL ?? ''

export function apiUrl(path: string): string {
  return `${base}${path.startsWith('/') ? path : `/${path}`}`
}

function xsrfToken(): string | null {
  const row = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))
  if (!row) return null
  return decodeURIComponent(row.slice('XSRF-TOKEN='.length))
}

export async function ensureCsrf(): Promise<void> {
  await fetch(apiUrl('/sanctum/csrf-cookie'), {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
}

type ApiInit = Omit<RequestInit, 'body'> & {
  json?: unknown
  body?: BodyInit | null
  idempotencyKey?: string
}

export async function apiFetch<T>(path: string, init: ApiInit = {}): Promise<T> {
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  headers.set('X-Requested-With', 'XMLHttpRequest')
  const token = xsrfToken()
  if (token) headers.set('X-XSRF-TOKEN', token)
  if (init.idempotencyKey) headers.set('Idempotency-Key', init.idempotencyKey)

  let body = init.body ?? null
  if (init.json !== undefined) {
    headers.set('Content-Type', 'application/json')
    body = JSON.stringify(init.json)
  }
  if (body instanceof FormData) headers.delete('Content-Type')

  const response = await fetch(apiUrl(path), {
    method: init.method ?? 'GET',
    headers,
    body,
    credentials: 'include',
    signal: init.signal,
  })

  if (response.status === 204) return undefined as T

  const contentType = response.headers.get('content-type') ?? ''
  if (!contentType.includes('application/json')) {
    if (!response.ok) throw parseApiError(response.status, null)
    return undefined as T
  }

  const payload: unknown = await response.json()
  if (!response.ok) throw parseApiError(response.status, payload)
  return payload as T
}

export async function apiDownload(path: string, signal?: AbortSignal): Promise<Blob> {
  const headers = new Headers({ Accept: '*/*', 'X-Requested-With': 'XMLHttpRequest' })
  const token = xsrfToken()
  if (token) headers.set('X-XSRF-TOKEN', token)
  const response = await fetch(apiUrl(path), { credentials: 'include', headers, signal })
  if (!response.ok) {
    const contentType = response.headers.get('content-type') ?? ''
    const payload = contentType.includes('application/json') ? await response.json() : null
    throw parseApiError(response.status, payload)
  }
  return response.blob()
}
