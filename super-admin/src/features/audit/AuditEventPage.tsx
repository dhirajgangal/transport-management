import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { showAuditEvent } from '@/api/platform'
import { PlatformPageHeader, UnavailableState } from '@/components/platform'
import { Card, ErrorState, Skeleton } from '@/components/ui'
import { AuditCompany } from '@/features/audit/AuditCompany'
import { redactRecord } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'

export function AuditEventPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const eventId = Number(params.eventId)
  const audit = useQuery({
    queryKey: ['platform-audit', 'detail', eventId],
    queryFn: ({ signal }) => showAuditEvent(eventId, signal),
    enabled: Number.isInteger(eventId) && eventId > 0,
  })
  const event = audit.data?.data.audit_event
  const details = event ? redactRecord(event.meta ?? {}) : null

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.accessEyebrow')}
        title={`${t('saas.auditTitle')} ${Number.isInteger(eventId) ? eventId : ''}`.trim()}
        designGu={t('saas.auditDetailGu')}
        description={t('saas.auditHelp')}
      />
      <p><Link className="text-sm font-semibold text-primary" to="/audit">{t('saas.auditTitle')}</Link></p>
      {audit.isLoading ? <Skeleton className="h-40" /> : null}
      {audit.isError ? (
        <ErrorState
          message={audit.error instanceof ApiRequestError ? audit.error.message : t('common.error')}
          onRetry={() => void audit.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {audit.data && !event ? <p className="text-sm text-[var(--muted)]">{t('saas.eventMissing')}</p> : null}
      {event && details ? (
        <Card title={event.action}>
          <dl className="divide-y divide-[var(--line)] text-sm">
            <div className="flex justify-between gap-3 py-2"><dt className="text-[var(--muted)]">{t('saas.columnCompany')}</dt><dd data-testid="audit-detail-company"><AuditCompany companyId={event.company_id} /></dd></div>
            <div className="flex justify-between gap-3 py-2"><dt className="text-[var(--muted)]">{t('saas.columnActor')}</dt><dd>{event.actor_user_id ?? <UnavailableState label={t('common.unavailable')} />}</dd></div>
            <div className="flex justify-between gap-3 py-2"><dt className="text-[var(--muted)]">{t('saas.columnResource')}</dt><dd>{event.subject_type ?? t('common.unavailable')} {event.subject_id ?? ''}</dd></div>
            <div className="flex justify-between gap-3 py-2"><dt className="text-[var(--muted)]">{t('saas.columnTime')}</dt><dd>{formatKolkata(event.created_at, i18n.language) ?? t('common.unavailable')}</dd></div>
          </dl>
          <pre className="mt-3 overflow-x-auto text-xs" data-testid="audit-detail">{JSON.stringify(details, null, 2)}</pre>
          <p className="mt-3 text-xs text-[var(--muted)]">{t('saas.immutable')}</p>
        </Card>
      ) : null}
    </div>
  )
}
