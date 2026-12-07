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
import { ConfirmDialog } from '@/components/overlays'
import { DataTable, PageHeader, SummaryStrip, textLink, UnavailableState } from '@/components/platform'
import { toast } from '@/components/toast'
import { Alert, Button, Card, DescriptionList, DescriptionRow, EmptyState, ErrorState, Field, FieldError, LoadingState, Select, StatusBadge, TextField } from '@/components/ui'
import { PlanPicker } from '@/features/companies/PlanPicker'
import { formatBytes } from '@/lib/bytes'
import { UsageMeter } from '@/features/subscriptions/UsageMeter'
import { EntitlementList } from '@/features/subscriptions/EntitlementList'
import { FreeAccessPanel } from '@/features/subscriptions/FreeAccessPanel'
import { toCents } from '@/features/billing/amounts'
import { parseTrialExtension, TRIAL_EXTENSION_MAX_DAYS } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'
import { Tabs } from '@/components/Tabs'
import { AccessBanner } from '@/features/subscriptions/AccessBanner'
import { accessDate } from '@/features/subscriptions/accessDate'
import { codeLabel } from '@/i18n/codes'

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
  const [confirmCancel, setConfirmCancel] = useState(false)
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
      toast(t('saas.actionDone'))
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
      setConfirmCancel(false)
      toast(t('saas.actionDone'))
      refresh()
    },
    onError: (error) => {
      setConfirmCancel(false)
      setNotice(error instanceof ApiRequestError ? error.message : t('common.error'))
    },
  })

  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('common.unavailable')
  const trialOpen = row?.status === 'trial_active' || row?.status === 'trial_expired'
  // A free record is never renewed, invoiced or re-priced; the server refuses these too.
  const freeRecord = row?.is_complimentary === true
  // Once free access has ended the company needs a trial or plan, so those controls return.
  const free = freeRecord && (row.status === 'active' || row.status === 'suspended')
  const accessType = subscription.data?.data.access_type
  const pending = mutation.isPending
  const canManage = useCanManagePlatform()
  const extraDaysInvalid = parseTrialExtension(extraDays) === null
  const enforcementLabel = (on: boolean) => (on ? t('saas.enforcementOn') : t('saas.enforcementOff'))

  if (!Number.isInteger(companyId) || companyId <= 0) {
    return <ErrorState message={t('common.error')} retryLabel={t('common.retry')} />
  }

  const group = 'border-t border-line pt-3 first:border-t-0 first:pt-0'
  const groupTitle = 'mb-2 text-sm font-semibold'

  return (
    <div className="space-y-3">
      <PageHeader
        title={row ? `${t('saas.detailTitle')} ${row.id}` : t('saas.detailTitle')}
        subtitle={row?.plan ? `${row.plan.name}${row.plan_version ? ` · v${row.plan_version.version_number}` : ''}` : undefined}
        actions={(
          <>
            {company ? <Button asChild tone="ghost"><Link to={`/companies/${companyId}`}>{t('saas.openCompany')}</Link></Button> : null}
            {canManage && row && !freeRecord && (row.status === 'active' || row.status === 'past_due') ? (
              <Button type="button" disabled={pending || billingOps.isPending} onClick={() => billingOps.mutate('renew')}>{t('saas.manageRenewal')}</Button>
            ) : null}
          </>
        )}
      />
      {subscription.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {subscription.isError ? (
        <ErrorState
          message={subscription.error instanceof ApiRequestError ? subscription.error.message : t('common.error')}
          onRetry={() => void subscription.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {notice ? <Alert tone="bad">{notice}</Alert> : null}
      {subscription.data ? (
        <>
          {accessType ? (
            <AccessBanner
              type={accessType}
              detail={[
                accessDate(t, i18n.language, { access_type: accessType, period_end: row?.current_period_end, trial_ends_at: row?.trial_ends_at }),
                free ? t('freeAccess.notBillable') : null,
              ].filter(Boolean).join(' · ') || (row ? t(`saas.subStatus.${row.status}`, { defaultValue: row.status }) : t('saas.noSubscription'))}
            />
          ) : null}
          <SummaryStrip
            items={[
              { label: t('saas.columnPlan'), value: row?.plan ? `${row.plan.name}${row.plan_version ? ` · v${row.plan_version.version_number}` : ''}` : <UnavailableState label={t('saas.noSubscription')} /> },
              { label: t('saas.price'), value: free ? t('freeAccess.free') : <DecimalValue value={row?.price_snapshot} currency={row?.currency} />, hint: free ? undefined : t('saas.priceHint') },
              { label: t('saas.columnStatus'), value: row ? <StatusBadge tone={tone(row.status)}>{t(`saas.subStatus.${row.status}`, { defaultValue: row.status })}</StatusBadge> : <UnavailableState label={t('saas.noSubscription')} />, hint: company ? `${t('saas.enforcement')}: ${enforcementLabel(company.subscription_enforcement)}` : t('common.unavailable') },
              { label: t('lists.expiry'), value: accessType === 'lifetime' ? t('freeAccess.never') : row?.current_period_end ? when(row.current_period_end) : <UnavailableState label={t('common.unavailable')} /> },
            ]}
          />
          <Tabs
            label={t('saas.detailTitle')}
            tabs={[
              { id: 'overview', label: t('tabs.overview'), content: (
                <>
          <FreeAccessPanel companyId={companyId} />

          <section>
            <h2 className="mb-2 text-base font-semibold">{t('saas.usage')}</h2>
            {usage.isLoading ? <LoadingState rows={2} label={t('common.loading')} className="p-0" /> : null}
            {usage.data ? (
              <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <UsageMeter testId="usage-vehicles" label={t('saas.vehicles')} used={usage.data.data.usage.vehicles} limit={usage.data.data.limits.vehicles} />
                <UsageMeter testId="usage-drivers" label={t('saas.drivers')} used={usage.data.data.usage.drivers} limit={usage.data.data.limits.drivers} />
                <UsageMeter testId="usage-users" label={t('saas.users')} used={usage.data.data.usage.users} limit={usage.data.data.limits.users} />
                <UsageMeter testId="usage-storage" label={t('saas.storage')} format={formatBytes} used={usage.data.data.usage.storage_bytes} limit={usage.data.data.limits.storage_bytes} />
              </div>
            ) : null}
          </section>
          <Card title={t('saas.entitlements')}>
            <EntitlementList held={entitlements?.feature_codes ?? []} enforced={entitlements?.mode !== 'compatibility_open'} catalog={features.isSuccess ? features.data.data.features : null} />
            <p className="mt-3 text-xs text-muted">{t('saas.policiesNote')}</p>
            <p className="mt-1 text-xs text-muted">{t('saas.pendingOps')}</p>
          </Card>
                </>
              ) },
              { id: 'manage', label: t('tabs.manage'), content: (
                <>
          <Card title={t('saas.actions')}>
            <ReadOnlyNotice />
            {free ? <Alert tone="info" className="mb-3">{t('tabs.freeManage')}</Alert> : null}
            <div className="grid items-start gap-x-6 gap-y-4 lg:grid-cols-2 xl:grid-cols-3">
              {free ? null : <section className="space-y-3">
                <h3 className={groupTitle}>{t('saas.groupPlan')}</h3>
                {canManage ? (
                  <>
                    <div>
                      <span className="mb-1.5 block text-xs font-semibold">{t('saas.columnPlan')}</span>
                      <PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={setPlanId} disabled={!canManage || billingOps.isPending} />
                    </div>
                    <Field label={t('saas.billingCycle')}>
                      <Select value={billingInterval} onChange={(event) => setBillingInterval(event.target.value as 'monthly' | 'yearly')}>
                        <option value="monthly">{t('companies.monthly')}</option>
                        <option value="yearly">{t('companies.yearly')}</option>
                      </Select>
                    </Field>
                    <div className="flex flex-wrap gap-2">
                      <Button type="button" tone="secondary" disabled={billingOps.isPending || !planId.trim()} onClick={() => billingOps.mutate('trial')}>{t('saas.startTrial')}</Button>
                      <Button type="button" disabled={billingOps.isPending || !planId.trim()} onClick={() => billingOps.mutate('assign')}>{trialOpen ? t('saas.convertPaid') : t('saas.assignPlan')}</Button>
                      {row && !freeRecord ? <Button type="button" tone="secondary" disabled={billingOps.isPending || changeDirection === null} title={priceDelta === 0 ? t('saas.samePrice') : t('saas.priceClass')} onClick={() => { if (changeDirection) billingOps.mutate(changeDirection) }}>{changeDirection === 'downgrade' ? t('saas.downgrade') : t('saas.upgrade')}</Button> : null}
                    </div>
                  </>
                ) : null}
                {row && !freeRecord ? <div className={group}>
                  <Field label={t('saas.requestId')} help={requestId ? t('saas.pendingChange', { id: requestId }) : t('saas.requestHint')}>
                    <TextField data-testid="plan-change-id" inputMode="numeric" value={requestId} onChange={(event) => setRequestId(event.target.value)} />
                  </Field>
                  <Button type="button" tone="secondary" className="mt-2" data-testid="apply-plan-change" disabled={!canManage || !requestId.trim() || pending} onClick={() => setAction('apply')}>{t('saas.apply')}</Button>
                </div> : null}
              </section>}
              {freeRecord || !canManage || !row ? null : <section className="space-y-3">
                <h3 className={groupTitle}>{t('saas.opsTitle')}</h3>
                {canManage ? (
                  <>
                    <div>
                      <Button type="button" tone="secondary" disabled={billingOps.isPending} onClick={() => billingOps.mutate('invoice')}>{t('saas.issueInvoice')}</Button>
                    </div>
                    {latest?.status === 'issued' ? <div className={group + ' !border-t !pt-3'}>
                      <Field label={t('saas.paymentReference')}>
                        <TextField value={reference} onChange={(event) => setReference(event.target.value)} />
                      </Field>
                      <Button type="button" tone="secondary" className="mt-2" disabled={billingOps.isPending || reference.trim() === ''} onClick={() => billingOps.mutate('pay')}>{t('saas.manualPay')}</Button>
                    </div> : null}
                  </>
                ) : null}
                <p className="text-xs text-muted">{t('saas.gatewayOff')}</p>
              </section>}
              <section className="space-y-3">
                <h3 className={groupTitle}>{t('saas.groupLifecycle')}</h3>
                {canManage && row && trialOpen ? <div>
                  <label className="block text-xs font-semibold" htmlFor="extend-days">{t('saas.extraDays')}</label>
                  <div className="mt-1.5 flex gap-2">
                    <TextField
                      id="extend-days"
                      className="w-24"
                      data-testid="extend-days"
                      inputMode="numeric"
                      value={extraDays}
                      aria-invalid={extraDaysInvalid}
                      aria-describedby="extend-days-error"
                      onChange={(event) => setExtraDays(event.target.value)}
                    />
                    <Button type="button" tone="secondary" data-testid="extend-trial" disabled={extraDaysInvalid || pending} onClick={() => setAction('extend')}>{t('saas.extend')}</Button>
                  </div>
                  <span id="extend-days-error"><FieldError>{extraDaysInvalid ? t('saas.extraDaysInvalid', { max: TRIAL_EXTENSION_MAX_DAYS }) : undefined}</FieldError></span>
                </div> : null}
                <div className={group + ' !border-t !pt-3 flex flex-wrap gap-2'}>
                  {canManage && row?.status === 'suspended' ? <Button type="button" tone="secondary" data-testid="reactivate-subscription" disabled={pending} onClick={() => setAction('reactivate')}>{t('saas.reactivate')}</Button> : null}
                  {canManage && company && !company.subscription_enforcement ? <Button type="button" tone="secondary" data-testid="enable-enforcement" disabled={pending} onClick={() => setAction('enforce')}>{t('saas.enforce')}</Button> : null}
                </div>
                <div className={group + ' !border-t !pt-3 flex flex-wrap gap-2'}>
                  {canManage && row && row.status !== 'suspended' && row.status !== 'cancelled' ? <Button type="button" tone="dangerOutline" data-testid="suspend-subscription" disabled={pending} onClick={() => setAction('suspend')}>{t('saas.suspend')}</Button> : null}
                  {canManage && row && !freeRecord && row.status !== 'cancelled' ? <Button type="button" tone="dangerOutline" data-testid="cancel-subscription" disabled={billingOps.isPending} onClick={() => setConfirmCancel(true)}>{t('saas.cancelSub')}</Button> : null}
                </div>
              </section>
            </div>
          </Card>

                </>
              ) },
              { id: 'billing', label: t('tabs.billing'), content: (
                <>
          <div className="grid items-start gap-3 lg:grid-cols-2">
            <Card title={t('saas.terms')}>
              <DescriptionList>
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
              </DescriptionList>
            </Card>
            <Card title={t('saas.latestInvoice')} action={<Link className={`${textLink} text-xs`} to={`/subscriptions/${companyId}/billing`}>{t('saas.billingTitle')}</Link>}>
              <DescriptionList>
                <DescriptionRow label={t('saas.invoice')}>{latest ? <Link className={textLink} to={`/subscriptions/${companyId}/invoices/${latest.id}`}>{latest.invoice_number}</Link> : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
                <DescriptionRow label={t('saas.amount')}>{latest ? <DecimalValue value={latest.total} currency={latest.currency} /> : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
                <DescriptionRow label={t('saas.dueOn')}>{latest?.due_at ? when(latest.due_at) : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
                <DescriptionRow label={t('saas.paidOn')}>{latest?.paid_at ? when(latest.paid_at) : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
                <DescriptionRow label={t('saas.payment')}>{latestPayment ? `${codeLabel(latestPayment.status, i18n.language)}${latestPayment.provider_reference ? ` · ${latestPayment.provider_reference}` : ''}` : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
                <DescriptionRow label={t('saas.enforcement')} testId="enforcement-state">{company ? enforcementLabel(company.subscription_enforcement) : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
              </DescriptionList>
            </Card>
          </div>
                </>
              ) },
              { id: 'history', label: t('tabs.history'), content: (
                <>
          <DataTable title={t('saas.history')} note={t('saas.readOnly')} loading={events.isLoading}>
            {(events.data?.data.events ?? []).length > 0 ? (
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
                      <td className="font-medium">{codeLabel(event.event_type, i18n.language)}</td>
                      <td>{[event.from_status, event.to_status].filter(Boolean).map((status) => codeLabel(status, i18n.language)).join(' → ') || t('common.unavailable')}</td>
                      <td>{event.actor_user_id ?? t('common.unavailable')}</td>
                      <td className="nowrap">{when(event.occurred_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : events.isLoading ? null : <div className="border-t border-line"><EmptyState compact title={t('common.empty')} /></div>}
          </DataTable>
                </>
              ) },
            ]}
          />
        </>
      ) : null}
      <ConfirmDialog
        open={action !== null}
        pending={pending}
        danger={action === 'suspend'}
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
      <ConfirmDialog
        open={confirmCancel}
        danger
        pending={billingOps.isPending}
        title={t('saas.confirmCancelTitle')}
        body={t('saas.confirmCancelBody', { id: companyId })}
        confirmLabel={t('saas.cancelSub')}
        cancelLabel={t('saas.keepSubscription')}
        onClose={() => setConfirmCancel(false)}
        onConfirm={() => {
          if (busy.current || !canManage) return
          busy.current = true
          billingOps.mutate('cancel', { onSettled: () => { busy.current = false } })
        }}
      />
    </div>
  )
}

function Term({ label, value, title }: { label: string; value: string | null; title?: string }) {
  const { t } = useTranslation()
  return (
    <DescriptionRow label={label} title={title}>
      {value && value !== t('common.unavailable') ? value : <UnavailableState label={value ?? t('common.unavailable')} />}
    </DescriptionRow>
  )
}
