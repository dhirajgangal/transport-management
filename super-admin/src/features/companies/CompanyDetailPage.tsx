import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import * as Dialog from '@radix-ui/react-dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { activateCompany, reactivateCompany, showCompany, suspendCompany } from '@/api/companies'
import { companySummaries } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { CompactKpiCard, DetailSection, KpiGrid, PlatformPageHeader, UnavailableState } from '@/components/platform'
import { Button, ErrorState, FieldError, Skeleton, TextField } from '@/components/ui'
import { formatKolkata } from '@/lib/datetime'

/** The suspend endpoint accepts a nullable reason of at most 500 characters. */
export const SUSPEND_REASON_MAX = 500

type Lifecycle = 'activate' | 'reactivate' | 'suspend'

const titleKey: Record<Lifecycle, string> = { activate: 'Activate', reactivate: 'Reactivate', suspend: 'Suspend' }

export function CompanyDetailPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const id = Number(params.companyId)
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
  const fields: Array<[string, string | null]> = [
    [t('companies.code'), company.code],
    [t('companies.status'), t(`status.${company.status}`)],
    [t('companies.currency'), company.currency],
    [t('companies.timezone'), company.timezone],
    [t('companies.city'), text(company.city)],
    [t('companies.address'), text(company.address)],
    [t('companies.contact'), text(company.contact_name)],
    [t('companies.ownerEmail'), text(company.contact_email)],
    [t('companies.ownerMobile'), text(company.contact_mobile)],
  ]
  const subscriptionLabel = facts
    ? facts.subscription_status === null
      ? t('saas.noSubscription')
      : [facts.plan_name, t(`saas.subStatus.${facts.subscription_status}`, { defaultValue: facts.subscription_status })].filter(Boolean).join(' · ')
    : null

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('companies.eyebrow')}
        title={company.name}
        description={t('companies.recordsNote')}
        actions={(
          <>
            <Button tone="ghost" asChild><Link to="/companies">{t('common.back')}</Link></Button>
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
      <KpiGrid>
        <CompactKpiCard label={t('companies.status')} hint={t('companies.recordsNote')} value={t(`status.${company.status}`)} />
        <CompactKpiCard label={t('companies.members')} hint={t('companies.membersMissing')} value={facts ? facts.member_count : <UnavailableState label={t('common.unavailable')} />} />
        <CompactKpiCard label={t('companies.vehicles')} hint={t('companies.planMissing')} value={facts ? facts.vehicle_count : <UnavailableState label={t('common.unavailable')} />} />
        <CompactKpiCard label={t('companies.renewal')} hint={t('companies.renewalMissing')} value={facts ? (formatKolkata(facts.period_end ?? facts.trial_ends_at, i18n.language) ?? t('saas.noSubscription')) : <UnavailableState label={t('common.unavailable')} />} />
      </KpiGrid>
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
                  : <Link className="text-primary" to={`/subscriptions/${company.id}`}>{subscriptionLabel}</Link>}
              </dd>
            </div>
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('nav.supportAccess')}</dt>
              <dd><UnavailableState label={t('common.unavailable')} /></dd>
            </div>
            <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
              <dt className="text-sm text-[var(--muted)]">{t('companies.dataScopeLabel')}</dt>
              <dd className="text-right font-medium">{t('companies.dataScope')}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 py-2">
              <dt className="text-sm text-[var(--muted)]">{t('profile.lastLogin')}</dt>
              <dd><UnavailableState label={t('common.unavailable')} /></dd>
            </div>
          </dl>
        </DetailSection>
      </div>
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
                disabled={pending || (action === 'suspend' && reasonTooLong)}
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
