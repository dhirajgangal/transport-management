import type { AccessType } from '@/api/complimentary'
import { apiDownload, apiFetch } from '@/api/client'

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
  is_complimentary?: boolean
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
  access_type?: AccessType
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
  lines?: Array<{ description: string | null; quantity: string; unit_amount: string; line_total: string }>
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
    complimentary?: number
    lifetime?: number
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
      kind: 'trial_expiry' | 'period_expiry' | 'complimentary_expiry'
      ends_at: string | null
      automatic_renewal: false
    }>
  }
  automatic_renewals: { available: false; reason: string }
  growth: { basis: string; available: boolean; has_activity: boolean; points: Array<{ month: string; count: number }> }
  company_growth?: { basis: string; available: boolean; has_activity: boolean; points: Array<{ month: string; count: number }> }
  plans?: Array<{
    plan_id: number
    plan_name: string | null
    plan_code: string | null
    subscriptions: number
    active: number
    trial: number
    expired: number
    cancelled: number
    usage: { vehicles: number; drivers: number; users: number; storage_bytes: number }
    limits: { vehicles: number | null; drivers: number | null; users: number | null; storage_bytes: number | null }
  }>
  revenue: {
    definition: string
    excluded_unpriced_active: number
    contracted_mrr: MoneyAmount[]
    verified_payments: MoneyAmount[]
    failed_payments: MoneyAmount[]
    synthetic_payments: MoneyAmount[]
    pending_invoices: MoneyAmount[]
    outstanding_invoices: MoneyAmount[]
    paid_by_month?: { basis: string; points: Array<{ month: string; amounts: MoneyAmount[] }> }
    mrr_by_plan?: Array<{ plan_name: string; amounts: MoneyAmount[] }>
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
  access_type?: AccessType
  is_complimentary?: boolean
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
  access_type?: AccessType
}

type CompanyStatus = 'trial' | 'active' | 'suspended' | 'expired'

export type PlatformReport = {
  period: DashboardPayload['period']
  companies: DashboardPayload['companies']
  company_growth: NonNullable<DashboardPayload['company_growth']>
  subscriptions: DashboardPayload['subscriptions']
  upcoming_period_expirations: DashboardPayload['upcoming_period_expirations']
  plans: NonNullable<DashboardPayload['plans']>
  revenue: Pick<DashboardPayload['revenue'], 'contracted_mrr' | 'outstanding_invoices' | 'pending_invoices' | 'paid_by_month' | 'mrr_by_plan'>
  operations: {
    fleet: { vehicles: number; drivers: number }
    trips: Array<{ status: string; count: number }>
    support: Array<{ status: string; count: number }>
  }
}

export function platformDashboard(range: { from?: string; to?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  if (range.from) params.set('from', range.from)
  if (range.to) params.set('to', range.to)
  const query = params.toString()
  return apiFetch<Envelope<DashboardPayload>>(`/api/v1/platform/dashboard${query ? `?${query}` : ''}`, { signal })
}

export function platformReports(range: { from?: string; to?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  if (range.from) params.set('from', range.from)
  if (range.to) params.set('to', range.to)
  const query = params.toString()
  return apiFetch<Envelope<PlatformReport>>(`/api/v1/platform/reports${query ? `?${query}` : ''}`, { signal })
}

export function downloadPlatformReport(format: 'xlsx' | 'pdf', range: { from?: string; to?: string }) {
  const params = new URLSearchParams({ format })
  if (range.from) params.set('from', range.from)
  if (range.to) params.set('to', range.to)
  return apiDownload(`/api/v1/platform/reports/export?${params.toString()}`)
}

export function companyStatusCounts(signal?: AbortSignal) {
  return apiFetch<Envelope<{ companies: Record<string, number> }>>('/api/v1/platform/company-status-counts', { signal })
}

export function companySummaries(companyIds: number[], signal?: AbortSignal) {
  const params = new URLSearchParams()
  companyIds.forEach((id) => params.append('company_ids[]', String(id)))
  return apiFetch<Envelope<{ summaries: CompanySummary[] }>>(`/api/v1/platform/saas/company-summaries?${params.toString()}`, { signal })
}

export function listSubscriptionDirectory(query: { page?: number; perPage?: number; search?: string; status?: string; access?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? 20))
  if (query.search) params.set('search', query.search)
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.access && query.access !== 'all') params.set('access', query.access)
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

export function listAuditEvents(query: { page?: number; companyId?: string; action?: string; from?: string; to?: string; actor?: string }, signal?: AbortSignal) {
  const params = new URLSearchParams()
  if (query.page) params.set('page', String(query.page))
  params.set('per_page', '25')
  if (query.companyId) params.set('company_id', query.companyId)
  if (query.action) params.set('action', query.action)
  if (query.from) params.set('from', query.from)
  if (query.to) params.set('to', query.to)
  if (query.actor) params.set('actor', query.actor)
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

export function startTrial(companyId: number, planId: number) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/companies/${companyId}/trial`, {
    method: 'POST',
    json: { plan_id: planId },
  })
}

export function assignSubscription(companyId: number, planId: number, billingInterval: 'monthly' | 'yearly' = 'monthly') {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/companies/${companyId}/assign`, {
    method: 'POST',
    json: { plan_id: planId, billing_interval: billingInterval },
  })
}

export function renewSubscription(subscriptionId: number) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/renew`, { method: 'POST' })
}

export function cancelSubscription(subscriptionId: number, reason: string) {
  return apiFetch<Envelope<{ subscription: PlatformSubscriptionRow }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/cancel`, {
    method: 'POST',
    json: { reason },
  })
}

export function requestPlanChange(companyId: number, planId: number, changeType: 'upgrade' | 'downgrade') {
  return apiFetch<Envelope<{ plan_change_request: { id: number; status: string; change_type: string } }>>(`/api/v1/platform/saas/companies/${companyId}/plan-change-requests`, {
    method: 'POST',
    json: { plan_id: planId, change_type: changeType },
  })
}

export function issueInvoice(subscriptionId: number) {
  return apiFetch<Envelope<{ invoice: { id: number; invoice_number: string; total: string; status: string } }>>(`/api/v1/platform/saas/subscriptions/${subscriptionId}/invoices`, { method: 'POST' })
}

export function recordManualPayment(invoiceId: number, reference: string) {
  return apiFetch<Envelope<{ payment: { id: number; status: string; provider: string } }>>(`/api/v1/platform/saas/invoices/${invoiceId}/manual-payment`, {
    method: 'POST',
    json: { reference },
  })
}

export type MoneyTotal = { currency: string; amount: string }

export type PlatformInvoiceRow = {
  id: number
  company_id: number
  company_name: string | null
  company_code: string | null
  saas_subscription_id: number | null
  invoice_number: string
  currency: string
  total: string
  status: string
  issued_at: string | null
  due_at: string | null
  paid_at: string | null
  outstanding: string
}

export type PlatformPaymentRow = {
  id: number
  company_id: number
  company_name: string | null
  saas_invoice_id: number | null
  invoice_number: string | null
  provider: string
  provider_reference: string | null
  currency: string
  amount: string
  status: string
  verified_at: string | null
}

export function listPlatformInvoices(query: { search?: string; status?: string; page?: number; per_page?: number }) {
  const params = new URLSearchParams()
  if (query.search) params.set('search', query.search)
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.page) params.set('page', String(query.page))
  if (query.per_page) params.set('per_page', String(query.per_page))
  const suffix = params.toString()
  return apiFetch<Envelope<{ invoices: PlatformInvoiceRow[]; summary: { paid: MoneyTotal[]; pending: MoneyTotal[]; outstanding: MoneyTotal[] } }>>(`/api/v1/platform/saas/invoices${suffix ? `?${suffix}` : ''}`)
}

export function listPlatformPayments(query: { search?: string; status?: string; page?: number; per_page?: number }) {
  const params = new URLSearchParams()
  if (query.search) params.set('search', query.search)
  if (query.status && query.status !== 'all') params.set('status', query.status)
  if (query.page) params.set('page', String(query.page))
  if (query.per_page) params.set('per_page', String(query.per_page))
  const suffix = params.toString()
  return apiFetch<Envelope<{ payments: PlatformPaymentRow[] }>>(`/api/v1/platform/saas/payments${suffix ? `?${suffix}` : ''}`)
}

export async function downloadInvoicePdf(invoiceId: number, invoiceNumber: string) {
  const blob = await apiDownload(`/api/v1/platform/saas/invoices/${invoiceId}/pdf`)
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `${invoiceNumber}.pdf`
  link.click()
  URL.revokeObjectURL(url)
}

export type PlatformSettings = {
  default_currency: string
  default_timezone: string
  reminder_days: number[]
  live_gateway_enabled: boolean
  proration_enabled: boolean
  grace_period_enabled: boolean
  repeat_trial_allowed: boolean
  automatic_renewal_charges_enabled: boolean
}

export function platformSettings(signal?: AbortSignal) {
  return apiFetch<Envelope<{ settings: PlatformSettings }>>('/api/v1/platform/settings', { signal })
}

export function savePlatformSettings(body: PlatformSettings) {
  return apiFetch<Envelope<{ settings: PlatformSettings }>>('/api/v1/platform/settings', { method: 'PUT', json: body })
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
