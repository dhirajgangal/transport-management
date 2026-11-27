import * as Dialog from '@radix-ui/react-dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { activateCompany, reactivateCompany, showCompany, suspendCompany } from '@/api/companies'
import { companySummaries } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { CompactKpiCard, DetailSection, KpiGrid, PlatformPageHeader, UnavailableState } from '@/components/platform'
import { Button, ErrorState, FieldError, Skeleton, TextField } from '@/components/ui'
import { formatKolkata } from '@/lib/datetime'

export function CompanyDetailPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const id = Number(params.companyId)
  const queryClient = useQueryClient()
  const [reason, setReason] = useState('')
  const [open, setOpen] = useState(false)
  const query = useQuery({
    queryKey: ['company', id],
    queryFn: ({ signal }) => showCompany(id, signal),
    enabled: Number.isInteger(id) && id > 0,
  })
  const refresh = async () => {
    await queryClient.invalidateQueries({ queryKey: ['company', id] })
    await queryClient.invalidateQueries({ queryKey: ['companies'] })
  }
  const suspend = useMutation({
    mutationFn: () => suspendCompany(id, reason.trim() === '' ? null : reason),
    onSuccess: async () => {
      setOpen(false)
      await refresh()
    },
  })
  const reactivate = useMutation({ mutationFn: () => reactivateCompany(id), onSuccess: refresh })
  const activate = useMutation({ mutationFn: () => activateCompany(id), onSuccess: refresh })
  const summary = useQuery({
    queryKey: ['company-summaries', id],
    queryFn: async ({ signal }) => (await companySummaries([id], signal)) ?? null,
    enabled: Number.isInteger(id) && id > 0,
  })
  const company = query.data
  const facts = summary.data?.data.summaries[0]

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
              <Button type="button" disabled={activate.isPending} onClick={() => activate.mutate()}>{t('companies.activate')}</Button>
            ) : null}
            {company.status === 'suspended' || company.status === 'expired' ? (
              <Button type="button" disabled={reactivate.isPending} onClick={() => reactivate.mutate()}>{t('companies.reactivate')}</Button>
            ) : null}
            {company.status !== 'suspended' ? (
              <Button type="button" tone="danger" onClick={() => setOpen(true)}>{t('companies.suspend')}</Button>
            ) : null}
          </>
        )}
      />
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
            <dt className="text-sm text-[var(--muted)]">{t('companies.planColumn')}</dt>
            <dd>{facts ? (facts.plan_name ?? t('saas.noSubscription')) : <UnavailableState label={t('common.unavailable')} />}</dd>
          </div>
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
            <dt className="text-sm text-[var(--muted)]">{t('nav.supportAccess')}</dt>
            <dd><UnavailableState label={t('common.unavailable')} /></dd>
          </div>
          <div className="flex items-start justify-between gap-3 border-b border-[var(--line)] py-2">
            <dt className="text-sm text-[var(--muted)]">{t('companies.dataScope')}</dt>
            <dd className="text-right font-medium">{t('companies.dataScope')}</dd>
          </div>
          <div className="flex items-start justify-between gap-3 py-2">
            <dt className="text-sm text-[var(--muted)]">{t('profile.lastLogin')}</dt>
            <dd><UnavailableState label={t('common.unavailable')} /></dd>
          </div>
        </dl>
      </DetailSection>
      </div>
      <FieldError>{suspend.error instanceof ApiRequestError ? suspend.error.message : undefined}</FieldError>
      <Dialog.Root open={open} onOpenChange={setOpen}>
        <Dialog.Portal>
          <Dialog.Overlay className="fixed inset-0 bg-black/40" />
          <Dialog.Content data-testid="suspend-dialog" className="fixed left-1/2 top-1/2 w-[min(100%,24rem)] -translate-x-1/2 -translate-y-1/2 rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 text-[var(--ink)]">
            <Dialog.Title className="text-lg font-semibold">{t('companies.suspend')}</Dialog.Title>
            <label className="mt-3 block text-sm">
              {t('companies.suspendReason')}
              <TextField className="mt-1" value={reason} onChange={(event) => setReason(event.target.value)} />
            </label>
            <div className="mt-4 flex gap-2">
              <Button type="button" tone="danger" disabled={suspend.isPending} onClick={() => suspend.mutate()}>{t('common.confirm')}</Button>
              <Dialog.Close asChild>
                <Button type="button" tone="ghost">{t('common.cancel')}</Button>
              </Dialog.Close>
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </div>
  )
}
