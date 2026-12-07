import { parseApiError } from '@/api/errors'
import { expireSession, sessionGeneration } from '@/features/auth/sessionBoundary'

function checkSession(path: string, status: number, generation: number) {
  if (generation !== sessionGeneration()) throw new DOMException('Session changed', 'AbortError')
  if ((status === 401 || status === 419) &&
      path !== '/api/v1/auth/platform/login' && path !== '/api/v1/auth/platform/logout') expireSession()
}

export function apiOrigin(raw: string | undefined): string {
  return (raw ?? '').trim().replace(/\/+$/, '').replace(/\/api(\/v1)?$/, '')
}

// An origin only: request paths already carry /api/v1 and /sanctum. A pasted ".../api/v1" is trimmed.
const base = apiOrigin(import.meta.env.VITE_API_BASE_URL)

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

  const generation = sessionGeneration()
  const response = await fetch(apiUrl(path), {
    method: init.method ?? 'GET',
    headers,
    body,
    credentials: 'include',
    signal: init.signal,
  })

  checkSession(path, response.status, generation)
  if (response.status === 204) return undefined as T

  const contentType = response.headers.get('content-type') ?? ''
  if (!contentType.includes('application/json')) {
    if (!response.ok) throw parseApiError(response.status, null)
    return undefined as T
  }

  const payload: unknown = await response.json()
  if (!response.ok) throw parseApiError(response.status, payload)
  checkSession(path, response.status, generation)
  return payload as T
}

export async function apiDownload(path: string, signal?: AbortSignal): Promise<Blob> {
  const headers = new Headers({ Accept: '*/*', 'X-Requested-With': 'XMLHttpRequest' })
  const token = xsrfToken()
  if (token) headers.set('X-XSRF-TOKEN', token)
  const generation = sessionGeneration()
  const response = await fetch(apiUrl(path), { credentials: 'include', headers, signal })
  checkSession(path, response.status, generation)
  if (!response.ok) {
    const contentType = response.headers.get('content-type') ?? ''
    const payload = contentType.includes('application/json') ? await response.json() : null
    throw parseApiError(response.status, payload)
  }
  const blob = await response.blob()
  checkSession(path, response.status, generation)
  return blob
}
