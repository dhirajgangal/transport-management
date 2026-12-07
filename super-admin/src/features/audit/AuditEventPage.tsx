import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { showAuditEvent } from '@/api/platform'
import { PageHeader, UnavailableState } from '@/components/platform'
import { Button, Card, DescriptionList, DescriptionRow, EmptyState, ErrorState, LoadingState } from '@/components/ui'
import { AuditCompany } from '@/features/audit/AuditCompany'
import { redactRecord } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'
import { codeLabel, resourceLabel } from '@/i18n/codes'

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
    <div className="space-y-3">
      <PageHeader
        title={`${t('saas.auditTitle')} ${Number.isInteger(eventId) ? eventId : ''}`.trim()}
        description={t('saas.auditHelp')}
        actions={<Button asChild tone="secondary"><Link to="/audit">{t('common.back')}</Link></Button>}
      />
      {audit.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {audit.isError ? (
        <ErrorState
          message={audit.error instanceof ApiRequestError ? audit.error.message : t('common.error')}
          onRetry={() => void audit.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {audit.data && !event ? <EmptyState title={t('saas.eventMissing')} /> : null}
      {event && details ? (
        <Card title={codeLabel(event.action, i18n.language)} note={t('saas.immutable')}>
          <p className="mb-2 font-mono text-xs text-muted">{event.action}</p>
          <DescriptionList>
            <DescriptionRow label={t('saas.columnCompany')} testId="audit-detail-company"><AuditCompany companyId={event.company_id} /></DescriptionRow>
            <DescriptionRow label={t('saas.columnActor')}>{event.actor_user_id ?? <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
            <DescriptionRow label={t('saas.columnResource')}>{resourceLabel(event.subject_type, i18n.language) || t('common.unavailable')} {event.subject_id ?? ''}</DescriptionRow>
            <DescriptionRow label={t('saas.columnTime')}>{formatKolkata(event.created_at, i18n.language) ?? t('common.unavailable')}</DescriptionRow>
          </DescriptionList>
          <pre className="mt-3 overflow-x-auto rounded-control border border-line bg-subtle p-3 text-xs" data-testid="audit-detail">{JSON.stringify(details, null, 2)}</pre>
        </Card>
      ) : null}
    </div>
  )
}
