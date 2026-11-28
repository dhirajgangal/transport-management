import { apiFetch } from '@/api/client'

export type UsageCounts = {
  vehicles: number
  drivers: number
  users: number
  storage_bytes: number
}

export type UsageLimits = {
  vehicles: number | null
  drivers: number | null
  users: number | null
  storage_bytes: number | null
}

export type PlatformSubscriptionRow = {
  id: number
  company_id: number
  status: string
  billing_interval: string | null
  currency: string
  price_snapshot: string | null
  trial_started_at: string | null
  trial_ends_at: string | null
  started_at: string | null
  current_period_start: string | null
  current_period_end: string | null
  suspended_at: string | null
  plan?: { id: number; code: string; name: string } | null
  plan_version?: { id: number; version_number: number } | null
}

export type EntitlementView = {
  mode: string
  status?: string | null
  feature_codes: string[]
  limits: UsageLimits
  usage: UsageCounts
  policies?: {
    grace_period_enabled?: boolean
    proration_enabled?: boolean
    repeat_trial_allowed?: boolean
  }
  live_gateway_enabled?: boolean
  pending_ops_preserved_on_entitlement_change?: boolean
}

export type SubscriptionView = {
  company: { id: number; subscription_enforcement: boolean; subscription_onboarded_at: string | null }
  subscription: PlatformSubscriptionRow | null
  entitlements: EntitlementView
}

export type SubscriptionEvent = {
  id: number
  event_type: string
  from_status: string | null
  to_status: string | null
  actor_user_id: number | null
  occurred_at: string | null
  payload: Record<string, unknown> | null
}

export type InvoiceRow = {
  id: number
  invoice_number: string
  currency: string
  subtotal: string
  tax_total: string
  total: string
  status: string
  issued_at: string | null
  due_at: string | null
  paid_at: string | null
  price_snapshot: unknown
}

export type PaymentRow = {
  saas_invoice_id?: number | null
  id: number
  provider: string
  provider_reference: string | null
  currency: string
  amount: string
  status: string
  failure_code: string | null
  verified_at: string | null
}

export type AuditEventRow = {
  id: number
  actor_user_id: number | null
  company_id: number | null
  action: string
  subject_type: string | null
  subject_id: number | null
  meta: Record<string, unknown> | null
  created_at: string | null
}

type Envelope<T> = { success: true; data: T; meta?: { page: number; per_page: number; total: number } }

export type MoneyAmount = { currency: string; amount: string }

export type DashboardPayload = {
  period: { from: string; to: string; timezone: string }
  companies: { total: number; active: number; trial: number; suspended: number; expired: number; new_in_period: number }
  subscriptions: {
    entity: 'current_subscription'
    active: number
    trial: number
    expired: number
    suspended: number
    past_due: number
    pending_payment: number
    cancelled: number
    none: number
  }
  upcoming_period_expirations: {
    within_days: number
    count: number
    rows: Array<{
      company_id: number
      company_name: string | null
      subscription_id: number
      plan_name: string | null
      kind: 'trial_expiry' | 'period_expiry'
      ends_at: string | null
      automatic_renewal: false
    }>
  }
  automatic_renewals: { available: false; reason: string }
  growth: { basis: string; available: boolean; has_activity: boolean; points: Array<{ month: string; count: number }> }
  revenue: {
    definition: string
    excluded_unpriced_active: number
    contracted_mrr: MoneyAmount[]
    verified_payments: MoneyAmount[]
    failed_payments: MoneyAmount[]
    synthetic_payments: MoneyAmount[]
    pending_invoices: MoneyAmount[]
    outstanding_invoices: MoneyAmount[]
  }
  runtime: { live_gateway_enabled: boolean; automatic_renewal_charges_enabled: boolean; test_provider: string }
}

export type SubscriptionDirectoryRow = {
  company_id: number
  company_name: string
  company_code: string
  company_status: CompanyStatus
  subscription_id: number | null
  subscription_status: string | null
  plan_name: string | null
  plan_code: string | null
  plan_version: number | null
  billing_interval: string | null
  currency: string | null
  price_snapshot: string | null
  trial_ends_at: string | null
  current_period_end: string | null
  renewal_available: false
}

export type CompanySummary = {
  company_id: number
  member_count: number
  vehicle_count: number
  subscription_status: string | null
  plan_name: string | null
  plan_version_id: number | null
  period_end: string | null
  trial_ends_at: string | null
}

type CompanyStatus = 'trial' | 'active' | 'suspended' | 'expired'

export function platformDashboard(range: { from?: string; to?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  if (range.from) params.set('from', range.from)
  if (range.to) params.set('to', range.to)
  const query = params.toString()
  return apiFetch<Envelope<DashboardPayload>>(`/api/v1/platform/dashboard${query ? `?${query}` : ''}`, { signal })
}

export function companyStatusCounts(signal?: AbortSignal) {
  return apiFetch<Envelope<{ companies: Record<string, number> }>>('/api/v1/platform/company-status-counts', { signal })
}

export function companySummaries(companyIds: number[], signal?: AbortSignal) {
  const params = new URLSearchParams()
  companyIds.forEach((id) => params.append('company_ids[]', String(id)))
  return apiFetch<Envelope<{ summaries: CompanySummary[] }>>(`/api/v1/platform/saas/company-summaries?${params.toString()}`, { signal })
}

export function listSubscriptionDirectory(query: { page?: number; perPage?: number; search?: string; status?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? 20))
  if (query.search) params.set('search', query.search)
  if (query.status && query.status !== 'all') params.set('status', query.status)
  return apiFetch<Envelope<{ subscriptions: SubscriptionDirectoryRow[]; counts: DashboardPayload['subscriptions'] }>>(`/api/v1/platform/saas/subscriptions?${params.toString()}`, { signal })
}

export function showAuditEvent(eventId: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ audit_event: AuditEventRow }>>(`/api/v1/platform/audit-events/${eventId}`, { signal })
}

export function showSubscription(companyId: number, signal?: AbortSignal) {
  return apiFetch<Envelope<SubscriptionView>>(`/api/v1/platform/saas/companies/${companyId}/subscription`, { signal })
}

export function showUsage(companyId: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ usage: UsageCounts; limits: UsageLimits }>>(`/api/v1/platform/saas/companies/${companyId}/usage`, { signal })
}

export function showSubscriptionEvents(companyId: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ events: SubscriptionEvent[] }>>(`/api/v1/platform/saas/companies/${companyId}/subscription-events`, { signal })
}

export function showBilling(companyId: number, signal?: AbortSignal) {
  return apiFetch<Envelope<{ invoices: InvoiceRow[]; payments: Array<PaymentRow & { request_payload?: unknown; verified_payload?: unknown }> }>>(
    `/api/v1/platform/saas/companies/${companyId}/billing`,
    { signal },
  ).then((body) => ({
    ...body,
    data: {
      invoices: body.data.invoices,
      payments: body.data.payments.map((payment) => ({
        id: payment.id,
        saas_invoice_id: payment.saas_invoice_id,
        provider: payment.provider,
        provider_reference: payment.provider_reference,
        currency: payment.currency,
        amount: payment.amount,
        status: payment.status,
        failure_code: payment.failure_code,
        verified_at: payment.verified_at,
      })),
    },
  }))
}

// Billing history is already scoped to one company. Unlinked attempts stay in that history.
export function latestInvoicePayment(payments: PaymentRow[] | undefined, invoiceId: number | undefined) {
  if (invoiceId === undefined || !Number.isSafeInteger(invoiceId) || invoiceId <= 0) return undefined
  return payments?.find((attempt) => attempt.saas_invoice_id === invoiceId)
}

export function listAuditEvents(query: { page?: number; companyId?: string; action?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  if (query.page) params.set('page', String(query.page))
  params.set('per_page', '25')
  if (query.companyId) params.set('company_id', query.companyId)
  if (query.action) params.set('action', query.action)
  return apiFetch<Envelope<{ audit_events: AuditEventRow[] }>>(`/api/v1/platform/audit-events?${params.toString()}`, { signal })
}

export function extendTrial(subscriptionId: number, extraDays: number) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/extend-trial`, {
    method: 'POST',
    json: { extra_days: extraDays },
  })
}

export function suspendSubscription(subscriptionId: number) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/suspend`, { method: 'POST' })
}

export function reactivateSubscription(subscriptionId: number) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/reactivate`, { method: 'POST' })
}

export function enableEnforcement(companyId: number) {
  return apiFetch<Envelope<{ company: { id: number; subscription_enforcement: boolean } }>>(`/api/v1/platform/saas/companies/${companyId}/enable-enforcement`, { method: 'POST' })
}

export class UnverifiedPlanChange extends Error {}

/**
 * Applies a stored plan-change request for the company on screen (B1-S1). The server binds the request to
 * that company and its current subscription and answers 404 for another company's request, so the client
 * only refuses malformed input. Before C3.1 the client cross-checked creation audit events instead.
 */
export async function applyPlanChange(companyId: number, requestId: string, signal: AbortSignal) {
  const changeRequestId = Number(requestId)
  if (!Number.isSafeInteger(companyId) || companyId <= 0 || !/^[1-9]\d*$/.test(requestId) || !Number.isSafeInteger(changeRequestId)) {
    throw new UnverifiedPlanChange('Plan change ownership is unverified')
  }
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(
    `/api/v1/platform/saas/companies/${companyId}/plan-change-requests/${changeRequestId}/apply`,
    { method: 'POST', signal },
  )
}
