import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import {
  applyPlanChange,
  enableEnforcement,
  extendTrial,
  reactivateSubscription,
  showBilling,
  showSubscription,
  showSubscriptionEvents,
  showUsage,
  suspendSubscription,
} from '@/api/platform'
import { listFeatures } from '@/api/saas'
import { DecimalValue } from '@/components/DecimalValue'
import { CompactKpiCard, DataTableCard, KpiGrid, PlatformPageHeader, StatusPill, UnavailableState } from '@/components/platform'
import { Button, Card, ConfirmDialog, ErrorState, Skeleton } from '@/components/ui'
import { featureKind } from '@/features/plans/entitlements'
import { UsageMeter } from '@/features/subscriptions/UsageMeter'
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
  const [action, setAction] = useState<Action>(null)
  const [extraDays, setExtraDays] = useState('7')
  const [requestId, setRequestId] = useState('')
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
  const row = subscription.data?.data.subscription ?? null
  const entitlements = subscription.data?.data.entitlements
  const company = subscription.data?.data.company
  const latest = billing.data?.data.invoices[0]
  const latestPayment = billing.data?.data.payments[0]

  function refresh() {
    void queryClient.invalidateQueries({ queryKey: ['platform-subscription', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-usage', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-events', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-billing', companyId] })
    void queryClient.invalidateQueries({ queryKey: ['platform-audit'] })
  }

  const mutation = useMutation({
    mutationFn: async (next: Exclude<Action, null>) => {
      if (busy.current) return
      busy.current = true
      try {
        if (next === 'extend') {
          if (!row) return
          await extendTrial(row.id, Number(extraDays))
        } else if (next === 'suspend') {
          if (!row) return
          await suspendSubscription(row.id)
        } else if (next === 'reactivate') {
          if (!row) return
          await reactivateSubscription(row.id)
        } else if (next === 'apply') {
          await applyPlanChange(Number(requestId))
        } else {
          await enableEnforcement(companyId)
        }
      } finally {
        busy.current = false
      }
    },
    onSuccess: () => {
      setNotice(null)
      setAction(null)
      refresh()
    },
    onError: (error) => {
      setNotice(error instanceof ApiRequestError ? error.message : t('common.error'))
      setAction(null)
    },
  })

  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('common.unavailable')
  const trialOpen = row?.status === 'trial_active' || row?.status === 'trial_expired'
  const pending = mutation.isPending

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
          <Button type="button" disabled title={t('saas.renewalOff')}>{t('saas.manageRenewal')}</Button>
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
            <CompactKpiCard label={t('saas.price')} value={<DecimalValue value={row?.price_snapshot} currency={row?.currency} />} hint={t('saas.priceHint')} />
            <CompactKpiCard label={t('saas.status')} value={row ? <StatusPill tone={tone(row.status)}>{t(`saas.subStatus.${row.status}`, { defaultValue: row.status })}</StatusPill> : <UnavailableState label={t('saas.noSubscription')} />} hint={company ? String(company.subscription_enforcement) : t('common.unavailable')} />
            <CompactKpiCard label={t('saas.renewal')} value={row?.current_period_end ? when(row.current_period_end) : <UnavailableState label={t('common.unavailable')} />} hint={t('saas.renewalHint')} />
            <CompactKpiCard label={t('saas.balance')} value={<UnavailableState label={t('common.unavailable')} />} hint={t('saas.balanceHint')} testId="balance-unavailable" />
          </KpiGrid>
          <div className="grid gap-4 lg:grid-cols-2">
            <Card title={t('saas.terms')}>
              <dl className="divide-y divide-[var(--line)] text-sm">
                <Term label={t('saas.cycle')} value={row?.billing_interval ?? null} />
                <Term label={t('saas.version')} value={row?.plan_version ? String(row.plan_version.version_number) : null} />
                <Term label={t('saas.currency')} value={row?.currency ?? null} />
                <Term label={t('saas.trialStart')} value={when(row?.trial_started_at)} />
                <Term label={t('saas.trialEnd')} value={when(row?.trial_ends_at)} />
                <Term label={t('saas.started')} value={when(row?.started_at)} />
                <Term label={t('saas.start')} value={when(row?.current_period_start)} />
                <Term label={t('saas.end')} value={when(row?.current_period_end)} />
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
                  <dt className="text-[var(--muted)]">{t('saas.payment')}</dt>
                  <dd>{latestPayment ? latestPayment.status : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
                <div className="flex justify-between gap-3 py-2">
                  <dt className="text-[var(--muted)]">{t('saas.enforcement')}</dt>
                  <dd>{company ? String(company.subscription_enforcement) : <UnavailableState label={t('common.unavailable')} />}</dd>
                </div>
              </dl>
              <Link className="mt-3 inline-block text-sm font-semibold text-primary" to={`/subscriptions/${companyId}/billing`}>{t('saas.billingTitle')}</Link>
            </Card>
          </div>
          <section>
            <h2 className="mb-3 text-base font-semibold">{t('saas.usage')}</h2>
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
                const feature = features.data?.data.features.find((item) => item.code === code)
                const kind = feature ? featureKind(feature) : 'available'
                const kindLabel = kind === 'planned' ? t('saas.planned') : kind === 'synthetic' ? t('saas.synthetic') : t('saas.operational')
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
            <div className="grid gap-3 md:grid-cols-2">
              <label className="block text-sm">
                {t('saas.extraDays')}
                <input
                  className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2"
                  data-testid="extend-days"
                  inputMode="numeric"
                  value={extraDays}
                  onChange={(event) => setExtraDays(event.target.value)}
                />
              </label>
              <label className="block text-sm">
                {t('saas.requestId')}
                <input
                  className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2"
                  data-testid="plan-change-id"
                  inputMode="numeric"
                  value={requestId}
                  onChange={(event) => setRequestId(event.target.value)}
                />
                <span className="mt-1 block text-xs text-[var(--muted)]">{t('saas.requestHint')}</span>
              </label>
            </div>
            <div className="mt-4 flex flex-wrap gap-2">
              <Button type="button" data-testid="extend-trial" disabled={!row || !trialOpen || pending} onClick={() => setAction('extend')}>{t('saas.extend')}</Button>
              <Button type="button" data-testid="suspend-subscription" disabled={!row || row.status === 'suspended' || pending} onClick={() => setAction('suspend')}>{t('saas.suspend')}</Button>
              <Button type="button" data-testid="reactivate-subscription" disabled={!row || row.status !== 'suspended' || pending} onClick={() => setAction('reactivate')}>{t('saas.reactivate')}</Button>
              <Button type="button" data-testid="apply-plan-change" disabled={!requestId.trim() || pending} onClick={() => setAction('apply')}>{t('saas.apply')}</Button>
              <Button type="button" tone="ghost" data-testid="enable-enforcement" disabled={pending} onClick={() => setAction('enforce')}>{t('saas.enforce')}</Button>
            </div>
          </Card>
          <p className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm text-[var(--muted)]">{t('saas.readOnly')}</p>
        </>
      ) : null}
      <ConfirmDialog
        open={action !== null}
        pending={pending}
        title={action ? t(`saas.confirm${action === 'extend' ? 'Extend' : action === 'suspend' ? 'Suspend' : action === 'reactivate' ? 'Reactivate' : action === 'apply' ? 'Apply' : 'Enforce'}Title`) : ''}
        body={action ? t(`saas.confirm${action === 'extend' ? 'Extend' : action === 'suspend' ? 'Suspend' : action === 'reactivate' ? 'Reactivate' : action === 'apply' ? 'Apply' : 'Enforce'}Body`) : ''}
        confirmLabel={t('saas.confirm')}
        cancelLabel={t('saas.cancel')}
        onClose={() => { if (!pending) setAction(null) }}
        onConfirm={() => { if (action) mutation.mutate(action) }}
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
