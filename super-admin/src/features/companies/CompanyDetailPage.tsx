import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import * as Dialog from '@radix-ui/react-dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useParams } from 'react-router'
import { activateCompany, reactivateCompany, showCompany, suspendCompany } from '@/api/companies'
import { companySummaries, showSubscription } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { CompactKpiCard, DetailSection, KpiGrid, PlatformPageHeader, UnavailableState } from '@/components/platform'
import { Button, ErrorState, FieldError, Skeleton, TextField } from '@/components/ui'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import { FreeAccessPanel } from '@/features/subscriptions/FreeAccessPanel'
import { formatKolkata } from '@/lib/datetime'

/** The suspend endpoint accepts a nullable reason of at most 500 characters. */
export const SUSPEND_REASON_MAX = 500

type Lifecycle = 'activate' | 'reactivate' | 'suspend'

const titleKey: Record<Lifecycle, string> = { activate: 'Activate', reactivate: 'Reactivate', suspend: 'Suspend' }

export function CompanyDetailPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const id = Number(params.companyId)
  const saved = Boolean((useLocation().state as { saved?: boolean } | null)?.saved)
  const queryClient = useQueryClient()
  const [reason, setReason] = useState('')
  const [action, setAction] = useState<Lifecycle | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  // A synchronous guard: React state cannot stop a second click before the next render.
  const busy = useRef(false)
  const query = useQuery({
    queryKey: ['company', id],
    queryFn: ({ signal }) => showCompany(id, signal),
    enabled: Number.isInteger(id) && id > 0,
  })
  const summary = useQuery({
    queryKey: ['company-summaries', id],
    queryFn: async ({ signal }) => (await companySummaries([id], signal)) ?? null,
    enabled: Number.isInteger(id) && id > 0,
  })
  const subscription = useQuery({
    queryKey: ['company-subscription', id],
    queryFn: ({ signal }) => showSubscription(id, signal),
    enabled: Number.isInteger(id) && id > 0,
  })
  const lifecycle = useMutation({
    mutationFn: async (next: Lifecycle) => {
      if (next === 'activate') await activateCompany(id)
      else if (next === 'reactivate') await reactivateCompany(id)
      else await suspendCompany(id, reason.trim() === '' ? null : reason.trim())
    },
    onSuccess: async () => {
      setNotice(null)
      setAction(null)
      setReason('')
      await queryClient.invalidateQueries({ queryKey: ['company', id] })
      await queryClient.invalidateQueries({ queryKey: ['companies'] })
      await queryClient.invalidateQueries({ queryKey: ['company-summaries', id] })
      await queryClient.invalidateQueries({ queryKey: ['company-status-counts'] })
      await queryClient.invalidateQueries({ queryKey: ['company-subscription', id] })
    },
    // The dialog stays open on failure so the operator can read the reason and retry or cancel.
    onError: (error) => setNotice(error instanceof ApiRequestError ? error.message : t('common.error')),
  })
  // The guard sits outside the mutation: a blocked click must not start a second, empty execution,
  // which would report success, close the dialog and hide the first request's error.
  const submit = (next: Lifecycle) => {
    if (busy.current || !canManage) return
    busy.current = true
    lifecycle.mutate(next, { onSettled: () => { busy.current = false } })
  }
  const company = query.data
  const facts = summary.data?.data.summaries[0]
  const pending = lifecycle.isPending
  const canManage = useCanManagePlatform()
  const reasonTooLong = reason.trim().length > SUSPEND_REASON_MAX

  const open = (next: Lifecycle) => {
    setNotice(null)
    setAction(next)
  }
  const close = () => {
    if (pending) return
    setAction(null)
    setNotice(null)
  }

  if (!Number.isInteger(id) || id <= 0) return <ErrorState message={t('errors.notFound')} retryLabel={t('common.retry')} />
  if (query.isLoading) return <Skeleton className="h-40" />
  if (query.isError || !company) {
    return (
      <ErrorState
        message={query.error instanceof ApiRequestError ? query.error.message : t('common.error')}
        onRetry={() => void query.refetch()}
        retryLabel={t('common.retry')}
      />
    )
  }

  const text = (value: string | null | undefined) => value ?? null
  const localeLabel = company.locale === 'hi' ? 'हिन्दी' : company.locale === 'gu' ? 'ગુજરાતી' : 'English'
  const fields: Array<[string, string | null]> = [
    [t('companies.code'), company.code],
    [t('companies.legalName'), text(company.legal_name)],
    [t('companies.locale'), localeLabel],
    [t('companies.status'), t(`status.${company.status}`)],
    [t('companies.currency'), company.currency],
    [t('companies.timezone'), company.timezone],
    [t('companies.city'), text(company.city)],
    [t('companies.address'), text(company.address)],
    [t('companies.contact'), text(company.contact_name)],
    [t('companies.contactEmail'), text(company.contact_email)],
    [t('companies.contactMobile'), text(company.contact_mobile)],
  ]
  const sub = subscription.data?.data.subscription ?? null
  const entitlements = subscription.data?.data.entitlements
  const quota = (used: number, limit: number | null) => limit === null ? `${used} · ${t('companies.unlimited')}` : `${used} / ${limit}`
  const storageLabel = (bytes: number) => {
    const gb = bytes / 1073741824
    return gb >= 0.1 ? `${Number(gb.toFixed(1))} GB` : `${bytes} B`
  }
  const storageQuota = (used: number, limit: number | null) => limit === null
    ? `${storageLabel(used)} · ${t('companies.unlimited')}`
    : `${storageLabel(used)} / ${storageLabel(limit)}`
  const expiry = formatKolkata(sub?.current_period_end ?? sub?.trial_ends_at ?? facts?.period_end ?? facts?.trial_ends_at, i18n.language)
  const accessType = subscription.data?.data.access_type ?? facts?.access_type
  const expiryLabel = accessType === 'lifetime' ? t('freeAccess.never') : expiry ?? (sub ? t('companies.expiryPending') : t('saas.noSubscription'))
  const subscriptionLabel = sub
    ? [sub.plan?.name, t(`saas.subStatus.${sub.status}`, { defaultValue: sub.status })].filter(Boolean).join(' · ')
    : facts
      ? facts.subscription_status === null
        ? t('saas.noSubscription')
        : [facts.plan_name, t(`saas.subStatus.${facts.subscription_status}`, { defaultValue: facts.subscription_status })].filter(Boolean).join(' · ')
      : null

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('companies.eyebrow')}
        title={company.name}
        description={`${company.code} · ${t(`status.${company.status}`)}`}
        actions={(
          <>
            <Button tone="ghost" asChild><Link to="/companies">{t('common.back')}</Link></Button>
            <Button asChild><Link to={`/companies/${company.id}/edit`}>{t('companies.editCompany')}</Link></Button>
            {company.status === 'trial' ? (
              <Button type="button" data-testid="company-activate" disabled={pending || !canManage} onClick={() => open('activate')}>{t('companies.activate')}</Button>
            ) : null}
            {company.status === 'suspended' || company.status === 'expired' ? (
              <Button type="button" data-testid="company-reactivate" disabled={pending || !canManage} onClick={() => open('reactivate')}>{t('companies.reactivate')}</Button>
            ) : null}
            {company.status !== 'suspended' ? (
              <Button type="button" tone="danger" data-testid="company-suspend" disabled={pending || !canManage} onClick={() => open('suspend')}>{t('companies.suspend')}</Button>
            ) : null}
          </>
        )}
      />
      <ReadOnlyNotice />
      {saved ? <p role="status" className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm">{t('companies.saved')}</p> : null}
      <KpiGrid>
        <CompactKpiCard label={t('companies.status')} hint={t('companies.lifecycle')} value={t(`status.${company.status}`)} />
        <CompactKpiCard label={t('companies.members')} hint={t('companies.usageTitle')} value={entitlements ? quota(entitlements.usage.users, entitlements.limits.users) : <UnavailableState label={t('common.unavailable')} />} />
        <CompactKpiCard label={t('companies.vehicles')} hint={t('companies.usageTitle')} value={entitlements ? quota(entitlements.usage.vehicles, entitlements.limits.vehicles) : <UnavailableState label={t('common.unavailable')} />} />
        <CompactKpiCard label={t('companies.expiry')} hint={sub?.billing_interval ? t(`companies.${sub.billing_interval}`) : t('companies.renewal')} value={expiryLabel} />
      </KpiGrid>
      <FreeAccessPanel companyId={company.id} />
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <DetailSection title={t('companies.profileSection')}>
          <dl className="grid gap-3">
            {fields.map(([label, value]) => (
              <div key={label} className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
                <dt className="text-sm text-[var(--muted)]">{label}</dt>
                <dd className="text-right font-medium">{value === null || value === '' ? t('common.unknown') : value}</dd>
              </div>
            ))}
          </dl>
        </DetailSection>
        <DetailSection title={t('companies.serviceSection')}>
          <dl className="grid gap-3">
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.subscriptionRow')}</dt>
              <dd className="text-right font-medium" data-testid="company-subscription">
                {subscriptionLabel === null
                  ? <UnavailableState label={t('common.unavailable')} />
                  : <span className="inline-flex flex-wrap items-center justify-end gap-2">{accessType ? <AccessBadge type={accessType} /> : null}<Link className="text-primary" to={`/subscriptions/${company.id}`}>{subscriptionLabel}</Link></span>}
              </dd>
            </div>
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.billing')}</dt>
              <dd className="text-right font-medium">{sub?.is_complimentary ? t('freeAccess.notBillable') : sub?.billing_interval ? t(`companies.${sub.billing_interval}`) : sub ? t(`saas.subStatus.${sub.status}`, { defaultValue: sub.status }) : t('saas.noSubscription')}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.price')}</dt>
              <dd className="text-right font-medium">{sub?.is_complimentary ? t('freeAccess.free') : sub?.price_snapshot ? `${sub.price_snapshot} ${sub.currency}` : sub ? t('companies.trialPrice') : t('saas.noSubscription')}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.expiry')}</dt>
              <dd className="text-right font-medium">{expiryLabel}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.dataScopeLabel')}</dt>
              <dd className="text-right font-medium">{t('companies.dataScope')}</dd>
            </div>
          </dl>
        </DetailSection>
      </div>
      <DetailSection title={t('companies.usageTitle')}>
        <dl className="grid gap-3 sm:grid-cols-2">
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.members')}</dt><dd className="font-medium">{entitlements ? quota(entitlements.usage.users, entitlements.limits.users) : t('common.unavailable')}</dd></div>
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.vehicles')}</dt><dd className="font-medium">{entitlements ? quota(entitlements.usage.vehicles, entitlements.limits.vehicles) : t('common.unavailable')}</dd></div>
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.drivers')}</dt><dd className="font-medium">{entitlements ? quota(entitlements.usage.drivers, entitlements.limits.drivers) : t('common.unavailable')}</dd></div>
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.storage')}</dt><dd className="font-medium">{entitlements ? storageQuota(entitlements.usage.storage_bytes, entitlements.limits.storage_bytes) : t('common.unavailable')}</dd></div>
        </dl>
      </DetailSection>
      {/* One dialog for the three lifecycle actions. Only suspend accepts a reason; the other endpoints take none. */}
      <Dialog.Root open={action !== null} onOpenChange={(next) => { if (!next) close() }}>
        <Dialog.Portal>
          <Dialog.Overlay className="fixed inset-0 bg-black/40" />
          <Dialog.Content data-testid={action === 'suspend' ? 'suspend-dialog' : 'lifecycle-dialog'} className="fixed left-1/2 top-1/2 w-[min(calc(100%-2rem),28rem)] -translate-x-1/2 -translate-y-1/2 rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 text-[var(--ink)]">
            <Dialog.Title className="text-lg font-semibold">{action ? t(`companies.confirm${titleKey[action]}Title`, { name: company.name }) : null}</Dialog.Title>
            <Dialog.Description className="mt-2 text-sm text-[var(--muted)]">{action ? t(`companies.confirm${titleKey[action]}Body`) : null}</Dialog.Description>
            {action === 'suspend' ? (
              <>
                <label className="mt-3 block text-sm">
                  {t('companies.suspendReasonOptional')}
                  <TextField className="mt-1" value={reason} aria-invalid={reasonTooLong} onChange={(event) => setReason(event.target.value)} />
                </label>
                <FieldError>{reasonTooLong ? t('companies.reasonTooLong', { max: SUSPEND_REASON_MAX }) : undefined}</FieldError>
              </>
            ) : null}
            {notice ? <p role="alert" className="mt-3 text-sm text-[var(--danger)]">{notice}</p> : null}
            <div className="mt-4 flex justify-end gap-2">
              <Dialog.Close asChild>
                <Button type="button" tone="ghost" disabled={pending}>{t('common.cancel')}</Button>
              </Dialog.Close>
              <Button
                type="button"
                tone={action === 'suspend' ? 'danger' : undefined}
                data-testid={action === 'suspend' ? 'confirm-suspend' : 'confirm-lifecycle'}
                disabled={pending || (action === 'suspend' && (reason.trim() === '' || reasonTooLong))}
                onClick={() => { if (action) submit(action) }}
              >
                {action ? t(`companies.${action}`) : null}
              </Button>
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </div>
  )
}
