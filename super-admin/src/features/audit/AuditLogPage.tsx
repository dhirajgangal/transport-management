import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listAuditEvents } from '@/api/platform'
import { DataTable, PageHeader, Pagination, RowLink, rowTitle } from '@/components/platform'
import { Button, DateField, EmptyState, FieldError, TextField } from '@/components/ui'
import { AuditCompany } from '@/features/audit/AuditCompany'
import { redactRecord } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'
import { codeLabel, recordSummary, resourceLabel } from '@/i18n/codes'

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
      <PageHeader
        title={t('saas.auditTitle')}
        description={t('saas.auditHelp')}
      />
      <DataTable
        title={t('saas.auditTitle')}
        note={t('saas.immutable')}
        loading={audit.isLoading}
        error={audit.isError ? (audit.error instanceof ApiRequestError ? audit.error.message : t('common.error')) : null}
        onRetry={() => void audit.refetch()}
        toolbar={(
          <form
            className="grid grid-cols-2 items-center gap-2 md:grid-cols-3 xl:grid-cols-[repeat(5,minmax(0,1fr))_auto]"
            onSubmit={(event) => {
              event.preventDefault()
              if (companyInvalid) return
              setPage(1)
              setSubmitted({ companyId: companyId.trim(), action: action.trim(), from: dateFrom, to: dateTo, actor: actor.trim() })
            }}
          >
            <TextField aria-label={t('saas.companyId')} placeholder={t('saas.companyId')} inputMode="numeric" aria-invalid={companyInvalid} aria-describedby="audit-company-error" value={companyId} onChange={(event) => setCompanyId(event.target.value)} />
            <TextField aria-label={t('saas.actionFilter')} placeholder={t('saas.actionFilter')} value={action} onChange={(event) => setAction(event.target.value)} />
            <TextField aria-label={t('reports.actor')} placeholder={t('reports.actor')} value={actor} onChange={(event) => setActor(event.target.value)} />
            <DateField aria-label={t('dashboard.rangeFrom')} title={t('dashboard.rangeFrom')} value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
            <DateField aria-label={t('dashboard.rangeTo')} title={t('dashboard.rangeTo')} value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
            <Button type="submit" tone="secondary" disabled={companyInvalid}>{t('common.filters')}</Button>
            <span id="audit-company-error" className="col-span-full empty:hidden"><FieldError>{companyInvalid ? t('saas.companyIdInvalid') : undefined}</FieldError></span>
          </form>
        )}
        footer={(
          <Pagination
            page={page}
            pages={pages}
            summary={t('companies.showing', { from, to, total })}
            onPrevious={() => setPage((current) => Math.max(1, current - 1))}
            onNext={() => setPage((current) => Math.min(pages, current + 1))}
          />
        )}
      >
        {audit.data ? (
          audit.data.data.audit_events.length > 0 ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.columnAction')}</th>
                  <th>{t('saas.columnCompany')}</th>
                  <th>{t('saas.columnActor')}</th>
                  <th>{t('saas.columnResource')}</th>
                  <th>{t('saas.columnTime')}</th>
                  <th>{t('saas.columnDetails')}</th>
                  <th className="actions"><span className="sr-only">{t('saas.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {audit.data.data.audit_events.map((event) => {
                  const details = recordSummary(redactRecord(event.meta ?? {}))
                  return (
                    <tr key={event.id}>
                      <td>
                        <Link className={rowTitle} to={`/audit/${event.id}`}>{codeLabel(event.action, i18n.language)}</Link>
                        <div className="font-mono text-2xs text-muted">{event.action}</div>
                      </td>
                      <td className="nowrap" data-testid={`audit-company-${event.id}`}><AuditCompany companyId={event.company_id} /></td>
                      <td>{event.actor_user_id ?? t('common.unavailable')}</td>
                      <td className="nowrap">{[resourceLabel(event.subject_type, i18n.language), event.subject_id].filter((part) => part !== null && part !== undefined && part !== '').join(' · ') || t('common.unavailable')}</td>
                      <td className="nowrap">{formatKolkata(event.created_at, i18n.language) ?? t('common.unavailable')}</td>
                      <td className="max-w-56 truncate text-xs text-muted" title={details} data-testid={`audit-meta-${event.id}`}>{details || '—'}</td>
                      <td className="actions"><RowLink label={t('saas.open')} to={`/audit/${event.id}`} /></td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          ) : <div className="border-t border-line"><EmptyState compact title={t('common.empty')} /></div>
        ) : null}
      </DataTable>
    </div>
  )
}
