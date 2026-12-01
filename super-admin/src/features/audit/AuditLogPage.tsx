import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listAuditEvents } from '@/api/platform'
import {
  DataTableCard,
  PlatformPageHeader,
  TablePagination,
  TableRowActions,
  TableToolbar,
} from '@/components/platform'
import { Button, ErrorState, FieldError, Skeleton, TextField } from '@/components/ui'
import { AuditCompany } from '@/features/audit/AuditCompany'
import { redactRecord } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'

export function AuditLogPage() {
  const { t, i18n } = useTranslation()
  const [page, setPage] = useState(1)
  const [companyId, setCompanyId] = useState('')
  const [action, setAction] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [actor, setActor] = useState('')
  const [submitted, setSubmitted] = useState({ companyId: '', action: '', from: '', to: '', actor: '' })
  // The API casts company_id to an integer, so text such as "abc" would silently search company 0.
  const companyInvalid = companyId.trim() !== '' && !/^[1-9]\d{0,18}$/.test(companyId.trim())
  const audit = useQuery({
    queryKey: ['platform-audit', page, submitted],
    queryFn: ({ signal }) => listAuditEvents({ page, companyId: submitted.companyId, action: submitted.action, from: submitted.from, to: submitted.to, actor: submitted.actor }, signal),
  })
  const total = audit.data?.meta?.total ?? 0
  const perPage = audit.data?.meta?.per_page ?? 25
  const pages = Math.max(1, Math.ceil(total / perPage))
  const from = total === 0 ? 0 : (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total)

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('saas.accessEyebrow')}
        title={t('saas.auditTitle')}
        designGu={t('saas.auditGu')}
        description={t('saas.auditHelp')}
        actions={(
          <>
            <Button type="button" disabled title={t('saas.exportRedactedOff')}>{t('saas.exportRedacted')}</Button>
            <Button type="button" tone="ghost" disabled title={t('saas.exportOff')}>{t('saas.export')}</Button>
          </>
        )}
      />
      <DataTableCard
        title={t('saas.auditTitle')}
        note={t('saas.immutable')}
        toolbar={(
          <TableToolbar>
            <form
              className="flex flex-wrap items-center gap-2"
              onSubmit={(event) => {
                event.preventDefault()
                if (companyInvalid) return
                setPage(1)
                setSubmitted({ companyId: companyId.trim(), action: action.trim(), from: dateFrom, to: dateTo, actor: actor.trim() })
              }}
            >
              <label className="text-sm">
                <span className="sr-only">{t('saas.companyId')}</span>
                <TextField aria-label={t('saas.companyId')} placeholder={t('saas.companyId')} inputMode="numeric" aria-invalid={companyInvalid} aria-describedby="audit-company-error" value={companyId} onChange={(event) => setCompanyId(event.target.value)} />
              </label>
              <label className="text-sm">
                <span className="sr-only">{t('saas.actionFilter')}</span>
                <TextField aria-label={t('saas.actionFilter')} placeholder={t('saas.actionFilter')} value={action} onChange={(event) => setAction(event.target.value)} />
              </label>
              <TextField aria-label={t('reports.actor')} placeholder={t('reports.actor')} value={actor} onChange={(event) => setActor(event.target.value)} />
              <input aria-label={t('dashboard.rangeFrom')} className="rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-[13px]" type="date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
              <input aria-label={t('dashboard.rangeTo')} className="rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-[13px]" type="date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
              <Button type="submit" disabled={companyInvalid}>{t('common.filters')}</Button>
              <span id="audit-company-error" className="basis-full"><FieldError>{companyInvalid ? t('saas.companyIdInvalid') : undefined}</FieldError></span>
            </form>
          </TableToolbar>
        )}
        footer={(
          <TablePagination
            page={page}
            pages={pages}
            previousLabel={t('common.previous')}
            nextLabel={t('common.next')}
            summary={t('companies.showing', { from, to, total })}
            onPrevious={() => setPage((current) => Math.max(1, current - 1))}
            onNext={() => setPage((current) => Math.min(pages, current + 1))}
          />
        )}
      >
        {audit.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {audit.isError ? (
          <div className="p-5">
            <ErrorState
              message={audit.error instanceof ApiRequestError ? audit.error.message : t('common.error')}
              onRetry={() => void audit.refetch()}
              retryLabel={t('common.retry')}
            />
          </div>
        ) : null}
        {audit.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('saas.columnAction')}</th>
                <th>{t('saas.columnCompany')}</th>
                <th>{t('saas.columnActor')}</th>
                <th>{t('saas.columnResource')}</th>
                <th>{t('saas.columnTime')}</th>
                <th>{t('saas.columnDetails')}</th>
                <th><span className="sr-only">{t('saas.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {audit.data.data.audit_events.map((event) => {
                const details = JSON.stringify(redactRecord(event.meta ?? {}))
                return (
                  <tr key={event.id}>
                    <td><Link className="font-semibold" to={`/audit/${event.id}`}>{event.action}</Link></td>
                    <td data-testid={`audit-company-${event.id}`}><AuditCompany companyId={event.company_id} /></td>
                    <td>{event.actor_user_id ?? t('common.unavailable')}</td>
                    <td>{[event.subject_type, event.subject_id].filter((part) => part !== null && part !== undefined).join(' · ') || t('common.unavailable')}</td>
                    <td>{formatKolkata(event.created_at, i18n.language) ?? t('common.unavailable')}</td>
                    <td className="max-w-xs truncate" data-testid={`audit-meta-${event.id}`}>{details}</td>
                    <td><TableRowActions label={t('saas.open')} to={`/audit/${event.id}`} /></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        ) : null}
      </DataTableCard>
    </div>
  )
}
