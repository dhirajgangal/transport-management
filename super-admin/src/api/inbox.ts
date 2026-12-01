import { apiFetch } from '@/api/client'

type Envelope<T> = { success: true; data: T; meta?: { page: number; per_page: number; total: number; unread_count?: number } }

export type PlatformNotification = {
  id: number
  type: string
  title: string
  body: string
  audience: string
  read: boolean
  created_at: string | null
  company?: { id: number; name: string } | null
}

export type SupportTicket = {
  id: number
  number: string
  subject: string
  priority: string
  status: string
  resolution?: string | null
  updated_at: string | null
  company?: { id: number; name: string } | null
  messages?: Array<{ id: number; body: string; author_name: string | null; author_side: string; created_at: string | null }>
}

export function listNotifications(query: { page: number; status?: string; q?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams({ page: String(query.page) })
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.q?.trim()) params.set('q', query.q.trim())
  return apiFetch<Envelope<{ notifications: PlatformNotification[] }>>(`/api/v1/platform/notifications?${params}`, { signal })
}

export function notificationUnread(signal?: AbortSignal) {
  return apiFetch<Envelope<{ unread_count: number }>>('/api/v1/platform/notifications/unread-count', { signal })
}

export function markNotificationRead(id: number) {
  return apiFetch<Envelope<{ unread_count: number }>>(`/api/v1/platform/notifications/${id}/read`, { method: 'POST' })
}

export function markAllNotificationsRead() {
  return apiFetch<Envelope<{ unread_count: number }>>('/api/v1/platform/notifications/read-all', { method: 'POST' })
}

export function listTickets(query: { page: number; status?: string; q?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams({ page: String(query.page) })
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.q?.trim()) params.set('q', query.q.trim())
  return apiFetch<Envelope<{ tickets: SupportTicket[] }>>(`/api/v1/platform/support/tickets?${params}`, { signal })
}

export function showTicket(id: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ ticket: SupportTicket }>>(`/api/v1/platform/support/tickets/${id}`, { signal })
}

export function createTicket(body: { company_id: number; subject: string; body: string; priority: string }) {
  return apiFetch<Envelope<{ ticket: SupportTicket }>>('/api/v1/platform/support/tickets', { method: 'POST', json: body })
}

export function updateTicket(id: number, body: { priority?: string; status?: string; resolution?: string | null }) {
  return apiFetch<Envelope<{ ticket: SupportTicket }>>(`/api/v1/platform/support/tickets/${id}`, { method: 'PATCH', json: body })
}

export function replyTicket(id: number, body: string) {
  return apiFetch<Envelope<{ ticket: SupportTicket }>>(`/api/v1/platform/support/tickets/${id}/replies`, { method: 'POST', json: { body } })
}
