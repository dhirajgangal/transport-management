import { formatMoney } from '@/lib/decimal'
import { formatBytes } from '@/lib/bytes'
import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useParams } from 'react-router'
import { activateCompany, reactivateCompany, showCompany, suspendCompany } from '@/api/companies'
import { companySummaries, showSubscription } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { Modal } from '@/components/overlays'
import { PageHeader, SummaryStrip, textLink, UnavailableState } from '@/components/platform'
import { Alert, Button, Card, DescriptionList, DescriptionRow, ErrorState, Field, LoadingState, StatusBadge, TextField } from '@/components/ui'
import { MembersCard } from '@/features/companies/MembersCard'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import { FreeAccessPanel } from '@/features/subscriptions/FreeAccessPanel'
import { formatKolkata } from '@/lib/datetime'
import { useCrumbName } from '@/components/shell/crumbName'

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
  useCrumbName(company?.name)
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
  if (query.isLoading) return <LoadingState label={t('common.loading')} />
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
    [t('lists.companyStatus'), t(`status.${company.status}`)],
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

  const quota = (label: string, used: number | undefined, limit: number | null | undefined, format: (value: number) => string = String) => ({
    label,
    value: used === undefined ? t('common.unavailable') : format(used),
    hint: used === undefined ? undefined
      : typeof limit === 'number' ? t('usage.ofLimit', { limit: format(limit) }) : t('usage.noLimit', { limit: t('companies.unlimited') }),
  })
  const usage = [
    quota(t('companies.members'), entitlements?.usage.users, entitlements?.limits.users),
    quota(t('companies.vehicles'), entitlements?.usage.vehicles, entitlements?.limits.vehicles),
    quota(t('companies.drivers'), entitlements?.usage.drivers, entitlements?.limits.drivers),
    quota(t('companies.storage'), entitlements?.usage.storage_bytes, entitlements?.limits.storage_bytes, formatBytes),
  ]
  const statusTone = company.status === 'active' ? 'ok' : company.status === 'trial' ? 'warn' : 'bad'

  return (
    <div className="space-y-3">
      <PageHeader
        title={company.name}
        badge={<StatusBadge tone={statusTone}>{t('lists.companyBadge', { status: t(`status.${company.status}`) })}</StatusBadge>}
        description={company.code}
        actions={(
          <>
            <Button tone="ghost" asChild><Link to="/companies">{t('common.back')}</Link></Button>
            <Button tone="secondary" asChild><Link to={`/companies/${company.id}/edit`}>{t('companies.editCompany')}</Link></Button>
            {company.status === 'trial' ? (
              <Button type="button" data-testid="company-activate" disabled={pending || !canManage} onClick={() => open('activate')}>{t('companies.activate')}</Button>
            ) : null}
            {company.status === 'suspended' || company.status === 'expired' ? (
              <Button type="button" data-testid="company-reactivate" disabled={pending || !canManage} onClick={() => open('reactivate')}>{t('companies.reactivate')}</Button>
            ) : null}
            {company.status !== 'suspended' ? (
              <Button type="button" tone="dangerOutline" data-testid="company-suspend" disabled={pending || !canManage} onClick={() => open('suspend')}>{t('companies.suspend')}</Button>
            ) : null}
          </>
        )}
      />
      <ReadOnlyNotice />
      {saved ? <Alert tone="ok">{t('companies.saved')}</Alert> : null}
      <SummaryStrip items={usage} />
      <FreeAccessPanel companyId={company.id} />
      <div className="grid items-start gap-3 lg:grid-cols-2">
        <Card title={t('companies.profileSection')}>
          <DescriptionList>
            {fields.map(([label, value]) => (
              <DescriptionRow key={label} label={label}>{value === null || value === '' ? <span className="font-normal text-muted">{t('common.unknown')}</span> : value}</DescriptionRow>
            ))}
          </DescriptionList>
        </Card>
        <Card title={t('companies.serviceSection')}>
          <DescriptionList>
            <DescriptionRow label={t('companies.subscriptionRow')} testId="company-subscription">
              {subscriptionLabel === null
                ? <UnavailableState label={t('common.unavailable')} />
                : <span className="inline-flex flex-wrap items-center justify-end gap-2">{accessType ? <AccessBadge type={accessType} /> : null}<Link className={textLink} to={`/subscriptions/${company.id}`}>{subscriptionLabel}</Link></span>}
            </DescriptionRow>
            <DescriptionRow label={t('companies.billing')}>{sub?.is_complimentary ? t('freeAccess.notBillable') : sub?.billing_interval ? t(`companies.${sub.billing_interval}`) : sub ? t(`saas.subStatus.${sub.status}`, { defaultValue: sub.status }) : t('saas.noSubscription')}</DescriptionRow>
            <DescriptionRow label={t('companies.price')}>{sub?.is_complimentary ? t('freeAccess.free') : sub?.price_snapshot ? formatMoney(sub.price_snapshot, sub.currency) : sub ? t('companies.trialPrice') : t('saas.noSubscription')}</DescriptionRow>
            <DescriptionRow label={t('companies.expiry')}>{expiryLabel}</DescriptionRow>
            <DescriptionRow label={t('companies.dataScopeLabel')}>{t('companies.dataScope')}</DescriptionRow>
          </DescriptionList>
        </Card>
      </div>
      <MembersCard companyId={company.id} />
      {/* One dialog for the three lifecycle actions. Only suspend accepts a reason; the other endpoints take none. */}
      {action ? (
        <Modal
          testId={action === 'suspend' ? 'suspend-dialog' : 'lifecycle-dialog'}
          title={t(`companies.confirm${titleKey[action]}Title`, { name: company.name })}
          description={t(`companies.confirm${titleKey[action]}Body`)}
          locked={pending}
          onClose={close}
          footer={(
            <>
              <Button type="button" tone="secondary" disabled={pending} onClick={close}>{t('common.cancel')}</Button>
              <Button
                type="button"
                tone={action === 'suspend' ? 'danger' : 'primary'}
                data-testid={action === 'suspend' ? 'confirm-suspend' : 'confirm-lifecycle'}
                loading={pending}
                disabled={action === 'suspend' && (reason.trim() === '' || reasonTooLong)}
                onClick={() => submit(action)}
              >
                {t(`companies.${action}`)}
              </Button>
            </>
          )}
        >
          {action === 'suspend' || notice ? (
            <div className="space-y-3">
              {action === 'suspend' ? (
                <Field label={t('companies.suspendReasonOptional')} error={reasonTooLong ? t('companies.reasonTooLong', { max: SUSPEND_REASON_MAX }) : undefined}>
                  <TextField value={reason} aria-invalid={reasonTooLong} onChange={(event) => setReason(event.target.value)} />
                </Field>
              ) : null}
              {notice ? <Alert tone="bad">{notice}</Alert> : null}
            </div>
          ) : null}
        </Modal>
      ) : null}
    </div>
  )
}
