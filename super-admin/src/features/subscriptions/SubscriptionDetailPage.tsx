import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import {
  applyPlanChange,
  UnverifiedPlanChange,
  latestInvoicePayment,
  enableEnforcement,
  extendTrial,
  issueInvoice,
  reactivateSubscription,
  recordManualPayment,
  cancelSubscription,
  renewSubscription,
  requestPlanChange,
  showBilling,
  showSubscription,
  showSubscriptionEvents,
  showUsage,
  startTrial,
  suspendSubscription,
  assignSubscription,
} from '@/api/platform'
import { listFeatures, listPlans } from '@/api/saas'
import { DecimalValue } from '@/components/DecimalValue'
import { CompactKpiCard, DataTableCard, KpiGrid, PlatformPageHeader, StatusPill, UnavailableState } from '@/components/platform'
import { Button, Card, ConfirmDialog, ErrorState, FieldError, Skeleton } from '@/components/ui'
import { featureKind } from '@/features/plans/entitlements'
import { PlanPicker } from '@/features/companies/PlanPicker'
import { UsageMeter } from '@/features/subscriptions/UsageMeter'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import { FreeAccessPanel } from '@/features/subscriptions/FreeAccessPanel'
import { toCents } from '@/features/billing/amounts'
import { parseTrialExtension, TRIAL_EXTENSION_MAX_DAYS } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'

type Action = 'extend' | 'suspend' | 'reactivate' | 'apply' | 'enforce' | null

function tone(status: string): 'ok' | 'warn' | 'bad' {
  if (status === 'active') return 'ok'
  if (status === 'suspended' || status === 'expired' || status === 'cancelled' || status === 'past_due' || status === 'trial_expired') return 'bad'
  return 'warn'
}

export function SubscriptionDetailPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const companyId = Number(params.companyId)
  const queryClient = useQueryClient()
  const busy = useRef(false)
  const verification = useRef<AbortController | null>(null)
  useEffect(() => () => verification.current?.abort(), [companyId])
  const [action, setAction] = useState<Action>(null)
  const [extraDays, setExtraDays] = useState('7')
  const [requestId, setRequestId] = useState('')
  const [planId, setPlanId] = useState('')
  const [billingInterval, setBillingInterval] = useState<'monthly' | 'yearly'>('monthly')
  const [reference, setReference] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const subscription = useQuery({
    queryKey: ['platform-subscription', companyId],
    queryFn: ({ signal }) => showSubscription(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  const usage = useQuery({
    queryKey: ['platform-usage', companyId],
    queryFn: ({ signal }) => showUsage(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  const events = useQuery({
    queryKey: ['platform-events', companyId],
    queryFn: ({ signal }) => showSubscriptionEvents(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  const billing = useQuery({
    queryKey: ['platform-billing', companyId],
    queryFn: ({ signal }) => showBilling(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const row = subscription.data?.data.subscription ?? null
  const entitlements = subscription.data?.data.entitlements
  const company = subscription.data?.data.company
  const latest = billing.data?.data.invoices[0]
  const selectedPlan = plans.data?.data.plans.find((plan) => String(plan.id) === planId)
  const targetPrice = row?.billing_interval === 'yearly' ? selectedPlan?.current_version?.price_yearly : selectedPlan?.current_version?.price_monthly
  const sameCurrency = !selectedPlan?.current_version?.currency || selectedPlan.current_version.currency === row?.currency
  const priceDelta = row?.price_snapshot && targetPrice && sameCurrency ? toCents(targetPrice) - toCents(row.price_snapshot) : null
  const changeDirection = priceDelta === null || priceDelta === 0 ? null : priceDelta > 0 ? 'upgrade' : 'downgrade'
  const latestPayment = latestInvoicePayment(billing.data?.data.payments, latest?.id)

  function refresh() {
    void queryClient.invalidateQueries({ queryKey: ['platform-subscription', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-usage', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-events', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-billing', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-audit'] })
  }

  const mutation = useMutation({
    // Preconditions throw rather than return: an early return would count as success and close the dialog.
    mutationFn: async (next: Exclude<Action, null>) => {
      if (next === 'apply') {
        verification.current = new AbortController()
        await applyPlanChange(companyId, requestId.trim(), verification.current.signal)
        return
      }
      if (next === 'enforce') {
        await enableEnforcement(companyId)
        return
      }
      if (!row) throw new Error('subscription_missing')
      if (next === 'extend') {
        const days = parseTrialExtension(extraDays)
        if (days === null) throw new Error('invalid_extra_days')
        await extendTrial(row.id, days)
      } else if (next === 'suspend') {
        await suspendSubscription(row.id)
      } else {
        await reactivateSubscription(row.id)
      }
    },
    onSuccess: () => {
      setNotice(null)
      setAction(null)
      refresh()
    },
    onError: (error) => {
      setNotice(error instanceof ApiRequestError ? error.message : error instanceof UnverifiedPlanChange ? t('saas.unverifiedChange') : t('common.error'))
      setAction(null)
    },
  })

  const billingOps = useMutation({
    mutationFn: async (kind: 'trial' | 'assign' | 'renew' | 'cancel' | 'upgrade' | 'downgrade' | 'invoice' | 'pay') => {
      const plan = Number(planId)
      if (kind === 'trial') return startTrial(companyId, plan)
      if (kind === 'assign') return assignSubscription(companyId, plan, billingInterval)
      if (!row) throw new Error('subscription_missing')
      if (kind === 'renew') return renewSubscription(row.id)
      if (kind === 'cancel') return cancelSubscription(row.id, 'platform')
      if (kind === 'upgrade' || kind === 'downgrade') return requestPlanChange(companyId, plan, kind)
      if (kind === 'invoice') return issueInvoice(row.id)
      if (!latest) throw new Error('invoice_missing')
      return recordManualPayment(latest.id, reference.trim())
    },
    onSuccess: (result) => {
      const change = result && typeof result === 'object' && 'data' in result
        ? (result as { data?: { plan_change_request?: { id?: number } } }).data?.plan_change_request
        : undefined
      if (change?.id) setRequestId(String(change.id))
      setNotice(null)
      refresh()
    },
    onError: (error) => setNotice(error instanceof ApiRequestError ? error.message : t('common.error')),
  })

  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('common.unavailable')
  const trialOpen = row?.status === 'trial_active' || row?.status === 'trial_expired'
  // Free access is never renewed, invoiced or re-priced; the server refuses these too.
  const free = row?.is_complimentary === true
  const accessType = subscription.data?.data.access_type
  const pending = mutation.isPending
  const canManage = useCanManagePlatform()
  const extraDaysInvalid = parseTrialExtension(extraDays) === null
  const enforcementLabel = (on: boolean) => (on ? t('saas.enforcementOn') : t('saas.enforcementOff'))

  if (!Number.isInteger(companyId) || companyId <= 0) {
    return <ErrorState message={t('common.error')} retryLabel={t('common.retry')} />
  }

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={row ? `${t('saas.detailTitle')} ${row.id}` : t('saas.detailTitle')}
        designGu={t('saas.detailGu')}
        subtitle={row?.plan ? `${row.plan.name}${row.plan_version ? ` · v${row.plan_version.version_number}` : ''}` : undefined}
        actions={(
          <Button
            type="button"
            disabled={!canManage || !row || free || pending || billingOps.isPending || (row.status !== 'active' && row.status !== 'past_due')}
            title={free ? t('freeAccess.notBillable') : row && (row.status === 'active' || row.status === 'past_due') ? undefined : t('saas.renewalOff')}
            onClick={() => billingOps.mutate('renew')}
          >
            {t('saas.manageRenewal')}
          </Button>
        )}
      />
      {subscription.isLoading ? <Skeleton className="h-40" /> : null}
      {subscription.isError ? (
        <ErrorState
          message={subscription.error instanceof ApiRequestError ? subscription.error.message : t('common.error')}
          onRetry={() => void subscription.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {notice ? <p role="alert" className="rounded-[12px] border border-danger/40 bg-[var(--surface)] px-4 py-3 text-sm">{notice}</p> : null}
      {subscription.data ? (
        <>
          <KpiGrid>
            <CompactKpiCard label={t('saas.price')} value={free ? t('freeAccess.free') : <DecimalValue value={row?.price_snapshot} currency={row?.currency} />} hint={free ? t('freeAccess.notBillable') : t('saas.priceHint')} />
            <CompactKpiCard label={t('saas.status')} value={row ? <span className="flex flex-wrap items-center gap-2"><StatusPill tone={tone(row.status)}>{t(`saas.subStatus.${row.status}`, { defaultValue: row.status })}</StatusPill>{accessType ? <AccessBadge type={accessType} /> : null}</span> : <UnavailableState label={t('saas.noSubscription')} />} hint={company ? enforcementLabel(company.subscription_enforcement) : t('common.unavailable')} />
            <CompactKpiCard label={t('saas.renewal')} value={accessType === 'lifetime' ? t('freeAccess.never') : row?.current_period_end ? when(row.current_period_end) : <UnavailableState label={t('common.unavailable')} />} hint={free ? t('freeAccess.notBillable') : t('saas.renewalHint')} />
            <CompactKpiCard label={t('saas.balance')} value={<UnavailableState label={t('common.unavailable')} />} hint={t('saas.balanceHint')} testId="balance-unavailable" />
          </KpiGrid>
          <FreeAccessPanel companyId={companyId} />
          <div className="grid gap-4 lg:grid-cols-2">
            <Card title={t('saas.terms')}>
              <dl className="divide-y divide-[var(--line)] text-sm">
                <Term label={t('saas.cycle')} value={row?.billing_interval === 'monthly' || row?.billing_interval === 'yearly' ? t(`companies.${row.billing_interval}`) : row?.billing_interval ?? null} />
                <Term label={t('saas.version')} value={row?.plan_version ? String(row.plan_version.version_number) : null} />
                <Term label={t('saas.currency')} value={row?.currency ?? null} />
                <Term label={t('saas.trialStart')} value={when(row?.trial_started_at)} />
                <Term label={t('saas.trialEnd')} value={when(row?.trial_ends_at)} />
                <Term label={t('saas.started')} value={when(row?.started_at)} />
                <Term label={t('saas.start')} value={when(row?.current_period_start)} />
                <Term label={t('saas.end')} value={when(row?.current_period_end)} />
                <Term label={t('companies.vehicles')} value={entitlements ? (entitlements.limits.vehicles === null ? t('saas.unlimited') : String(entitlements.limits.vehicles)) : null} />
                <Term label={t('saas.payment')} value={latest ? t(latest.status === 'paid' ? 'saas.paid' : 'saas.issued') : null} />
                <Term label={t('saas.renewalMethod')} value={null} title={t('saas.renewalOff')} />
              </dl>
            </Card>
            <Card title={t('saas.latestInvoice')}>
              <dl className="divide-y divide-[var(--line)] text-sm">
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.invoice')}</dt>
                  <dd>{latest ? <Link className="font-semibold text-primary" to={`/subscriptions/${companyId}/invoices/${latest.id}`}>{latest.invoice_number}</Link> : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.amount')}</dt>
                  <dd>{latest ? <DecimalValue value={latest.total} currency={latest.currency} /> : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.dueOn')}</dt>
                  <dd>{latest?.due_at ? when(latest.due_at) : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.paidOn')}</dt>
                  <dd>{latest?.paid_at ? when(latest.paid_at) : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.payment')}</dt>
                  <dd>{latestPayment ? `${latestPayment.status}${latestPayment.provider_reference ? ` · ${latestPayment.provider_reference}` : ''}` : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.enforcement')}</dt>
                  <dd data-testid="enforcement-state">{company ? enforcementLabel(company.subscription_enforcement) : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
              </dl>
              <Link className="mt-3 inline-block text-sm font-semibold text-primary" to={`/subscriptions/${companyId}/billing`}>{t('saas.billingTitle')}</Link>
            </Card>
          </div>
          <section>
            <h2 className="mb-3 text-[16px] font-bold tracking-[-0.25px]">{t('saas.usage')}</h2>
            {usage.isLoading ? <Skeleton className="h-24" /> : null}
            {usage.data ? (
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <UsageMeter testId="usage-vehicles" label={t('saas.vehicles')} used={usage.data.data.usage.vehicles} limit={usage.data.data.limits.vehicles} />
                <UsageMeter testId="usage-drivers" label={t('saas.drivers')} used={usage.data.data.usage.drivers} limit={usage.data.data.limits.drivers} />
                <UsageMeter testId="usage-users" label={t('saas.users')} used={usage.data.data.usage.users} limit={usage.data.data.limits.users} />
                <UsageMeter testId="usage-storage" label={t('saas.storage')} used={usage.data.data.usage.storage_bytes} limit={usage.data.data.limits.storage_bytes} />
              </div>
            ) : null}
          </section>
          <Card title={t('saas.entitlements')}>
            <ul className="flex flex-wrap gap-2">
              {(entitlements?.feature_codes ?? []).length === 0 ? <li><UnavailableState label={t('common.unavailable')} /></li> : null}
              {(entitlements?.feature_codes ?? []).map((code) => {
                const feature = features.isSuccess ? features.data.data.features.find((item) => item.code === code) : undefined
                const kind = feature ? featureKind(feature) : 'unknown'
                const kindLabel = kind === 'unknown' ? t('common.unknown') : kind === 'planned' ? t('saas.planned') : kind === 'synthetic' ? t('saas.synthetic') : t('saas.operational')
                return <li key={code} className="rounded-full border border-[var(--line)] px-3 py-1 text-xs">{feature?.name ?? code} · {kindLabel}</li>
              })}
            </ul>
            <p className="mt-3 text-xs text-[var(--muted)]">{t('saas.policiesNote')}</p>
            <p className="mt-1 text-xs text-[var(--muted)]">{t('saas.pendingOps')}</p>
            <p className="mt-1 text-xs text-[var(--muted)]">{t('saas.gatewayOff')}</p>
          </Card>
          <DataTableCard title={t('saas.history')} note={t('saas.readOnly')}>
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.columnAction')}</th>
                  <th>{t('saas.status')}</th>
                  <th>{t('saas.columnActor')}</th>
                  <th>{t('saas.columnTime')}</th>
                </tr>
              </thead>
              <tbody>
                {(events.data?.data.events ?? []).map((event) => (
                  <tr key={event.id}>
                    <td>{event.event_type}</td>
                    <td>{[event.from_status, event.to_status].filter(Boolean).join(' → ') || t('common.unavailable')}</td>
                    <td>{event.actor_user_id ?? t('common.unavailable')}</td>
                    <td>{when(event.occurred_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </DataTableCard>
          <Card title={t('saas.actions')}>
            <ReadOnlyNotice />
            <div className="grid gap-3 md:grid-cols-2">
              <label className="block text-sm">
                {t('saas.extraDays')}
                <input
                  className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2"
                  data-testid="extend-days"
                  inputMode="numeric"
                  value={extraDays}
                  aria-invalid={extraDaysInvalid}
                  aria-describedby="extend-days-error"
                  onChange={(event) => setExtraDays(event.target.value)}
                />
                <span id="extend-days-error"><FieldError>{extraDaysInvalid ? t('saas.extraDaysInvalid', { max: TRIAL_EXTENSION_MAX_DAYS }) : undefined}</FieldError></span>
              </label>
              <label className="block text-[12px] font-semibold">
                {t('saas.requestId')}
                <input
                  className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px] font-normal"
                  data-testid="plan-change-id"
                  inputMode="numeric"
                  value={requestId}
                  onChange={(event) => setRequestId(event.target.value)}
                />
                <span className="mt-1 block text-[11px] font-normal text-[var(--muted)]">{requestId ? t('saas.pendingChange', { id: requestId }) : t('saas.requestHint')}</span>
              </label>
            </div>
            <div className="mt-4 flex flex-wrap gap-2">
              <Button type="button" data-testid="extend-trial" disabled={!canManage || !row || !trialOpen || extraDaysInvalid || pending} onClick={() => setAction('extend')}>{t('saas.extend')}</Button>
              <Button type="button" data-testid="suspend-subscription" disabled={!canManage || !row || row.status === 'suspended' || pending} onClick={() => setAction('suspend')}>{t('saas.suspend')}</Button>
              <Button type="button" data-testid="reactivate-subscription" disabled={!canManage || !row || row.status !== 'suspended' || pending} onClick={() => setAction('reactivate')}>{t('saas.reactivate')}</Button>
              <Button type="button" data-testid="apply-plan-change" disabled={!canManage || !requestId.trim() || pending} onClick={() => setAction('apply')}>{t('saas.apply')}</Button>
              <Button type="button" tone="ghost" data-testid="enable-enforcement" disabled={!canManage || !company || company.subscription_enforcement || pending} title={company?.subscription_enforcement ? t('saas.enforcementAlreadyOn') : undefined} onClick={() => setAction('enforce')}>{t('saas.enforce')}</Button>
            </div>
            {canManage ? (
              <div className="mt-4 grid gap-3 border-t border-[var(--line)] pt-4">
                <p className="text-sm font-semibold">{t('saas.opsTitle')}</p>
                <label className="block text-[12px] font-semibold">
                  {t('saas.columnPlan')}
                  <div className="mt-1 font-normal"><PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={setPlanId} disabled={!canManage || billingOps.isPending} /></div>
                </label>
                <label className="block text-[12px] font-semibold">
                  {t('saas.billingCycle')}
                  <select className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px] font-normal" value={billingInterval} onChange={(event) => setBillingInterval(event.target.value as 'monthly' | 'yearly')}>
                    <option value="monthly">{t('companies.monthly')}</option>
                    <option value="yearly">{t('companies.yearly')}</option>
                  </select>
                </label>
                <label className="block text-sm">
                  {t('saas.paymentReference')}
                  <input className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2" value={reference} onChange={(event) => setReference(event.target.value)} />
                </label>
                <div className="flex flex-wrap gap-2">
                  <Button type="button" disabled={billingOps.isPending || !planId.trim()} onClick={() => billingOps.mutate('trial')}>{t('saas.startTrial')}</Button>
                  <Button type="button" disabled={billingOps.isPending || !planId.trim()} onClick={() => billingOps.mutate('assign')}>{trialOpen ? t('saas.convertPaid') : t('saas.assignPlan')}</Button>
                  <Button type="button" disabled={billingOps.isPending || !row || free || changeDirection === null} title={priceDelta === 0 ? t('saas.samePrice') : t('saas.priceClass')} onClick={() => { if (changeDirection) billingOps.mutate(changeDirection) }}>{changeDirection === 'downgrade' ? t('saas.downgrade') : t('saas.upgrade')}</Button>
                  <Button type="button" disabled={billingOps.isPending || !row || free} onClick={() => billingOps.mutate('invoice')}>{t('saas.issueInvoice')}</Button>
                  <Button type="button" disabled={billingOps.isPending || !latest || latest.status !== 'issued' || reference.trim() === ''} onClick={() => billingOps.mutate('pay')}>{t('saas.manualPay')}</Button>
                  <Button type="button" tone="ghost" disabled={billingOps.isPending || !row || free || row.status === 'cancelled'} title={free ? t('freeAccess.useRevoke') : undefined} onClick={() => billingOps.mutate('cancel')}>{t('saas.cancelSub')}</Button>
                </div>
              </div>
            ) : null}
          </Card>
          <p className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm text-[var(--muted)]">{t('saas.readOnly')}</p>
        </>
      ) : null}
      <ConfirmDialog
        open={action !== null}
        pending={pending}
        title={action ? t(`saas.confirm${action === 'extend' ? 'Extend' : action === 'suspend' ? 'Suspend' : action === 'reactivate' ? 'Reactivate' : action === 'apply' ? 'Apply' : 'Enforce'}Title`) : ''}
        body={action === 'apply'
          ? `${t('saas.confirmApplyBody')} ${t('saas.companyId')} ${companyId} · ${t('saas.requestId')} ${requestId.trim()}`
          : action ? t(`saas.confirm${action === 'extend' ? 'Extend' : action === 'suspend' ? 'Suspend' : action === 'reactivate' ? 'Reactivate' : 'Enforce'}Body`) : ''}
        confirmLabel={t('saas.confirm')}
        cancelLabel={t('saas.cancel')}
        onClose={() => { if (!pending) setAction(null) }}
        onConfirm={() => {
          // Guarded at the click: a blocked confirmation never starts a second execution.
          if (!action || busy.current || !canManage) return
          busy.current = true
          mutation.mutate(action, { onSettled: () => { busy.current = false } })
        }}
      />
    </div>
  )
}

function Term({ label, value, title }: { label: string; value: string | null; title?: string }) {
  const { t } = useTranslation()
  return (
    <div className="flex justify-between gap-3 py-2" title={title}>
      <dt className="text-[var(--muted)]">{label}</dt>
      <dd>{value && value !== t('common.unavailable') ? value : <UnavailableState label={value ?? t('common.unavailable')} />}</dd>
    </div>
  )
}
