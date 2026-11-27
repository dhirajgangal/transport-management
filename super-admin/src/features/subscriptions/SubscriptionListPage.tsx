import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listSubscriptionDirectory, type SubscriptionDirectoryRow } from '@/api/platform'
import {
  CompactKpiCard,
  DataTableCard,
  DateRangeFilter,
  FilterButton,
  KpiGrid,
  PlatformPageHeader,
  SearchField,
  StatusFilter,
  StatusPill,
  TablePagination,
  TableRowActions,
  TableToolbar,
  UnavailableState,
} from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'
import { ApiRequestError } from '@/api/errors'
import { formatKolkata } from '@/lib/datetime'

const SUBSCRIPTION_STATUSES = [
  'all',
  'none',
  'trial_active',
  'trial_expired',
  'pending_payment',
  'active',
  'past_due',
  'expired',
  'cancelled',
  'suspended',
] as const

function companyTone(status: SubscriptionDirectoryRow['company_status']): 'ok' | 'warn' | 'bad' {
  if (status === 'active') return 'ok'
  if (status === 'suspended' || status === 'expired') return 'bad'
  return 'warn'
}

function subscriptionTone(status: string): 'ok' | 'warn' | 'bad' {
  if (status === 'active') return 'ok'
  if (status === 'suspended' || status === 'expired' || status === 'cancelled' || status === 'past_due' || status === 'trial_expired') return 'bad'
  return 'warn'
}

export function SubscriptionListPage() {
  const { t, i18n } = useTranslation()
  const [page, setPage] = useState(1)
  const [filter, setFilter] = useState('')
  const [status, setStatus] = useState<(typeof SUBSCRIPTION_STATUSES)[number]>('all')
  const directory = useQuery({
    queryKey: ['platform-subscriptions', page, filter, status],
    queryFn: async ({ signal }) => (await listSubscriptionDirectory({ page, search: filter.trim(), status }, signal)) ?? null,
  })
  const counts = directory.data?.data.counts
  const rows = directory.data?.data.subscriptions ?? []
  const total = directory.data?.meta?.total ?? 0
  const perPage = directory.data?.meta?.per_page ?? 20
  const pages = Math.max(1, Math.ceil(total / perPage))
  const from = total === 0 ? 0 : (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total)
  const cards = [
    ['active', counts?.active],
    ['trial', counts?.trial],
    ['expired', counts?.expired],
    ['suspended', counts?.suspended],
  ] as const

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('saas.listTitle')}
        designGu={t('saas.listGu')}
        description={t('saas.listHelp')}
        actions={(
          <>
            <Button type="button" disabled title={t('saas.createOff')}>{t('saas.create')}</Button>
            <Button type="button" tone="ghost" disabled title={t('saas.exportOff')}>{t('saas.export')}</Button>
          </>
        )}
      />
      <KpiGrid>
        {cards.map(([key, value]) => (
          <CompactKpiCard
            key={key}
            label={t(`saas.${key}`)}
            value={typeof value === 'number' ? value : <UnavailableState label={t('common.unavailable')} />}
            hint={t('saas.totalsHint')}
            testId={`subscription-total-${key}`}
          />
        ))}
      </KpiGrid>
      <DataTableCard
        title={t('saas.listTitle')}
        note={t('saas.recordsNote')}
        toolbar={(
          <TableToolbar>
            <SearchField label={t('common.search')} value={filter} onChange={(event) => { setFilter(event.target.value); setPage(1) }} />
            <StatusFilter
              label={t('saas.columnStatus')}
              value={status}
              onChange={(value) => { setStatus(value as (typeof SUBSCRIPTION_STATUSES)[number]); setPage(1) }}
              options={SUBSCRIPTION_STATUSES.map((value) => ({
                value,
                label: value === 'all' ? t('plans.allStatuses') : value === 'none' ? t('saas.noSubscription') : t(`saas.subStatus.${value}`),
              }))}
            />
            <DateRangeFilter label={t('common.dateRange')} reason={t('saas.dateOff')} />
            <FilterButton label={t('common.filters')} reason={t('saas.filtersOff')} />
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
        <p className="px-5 pb-2 text-xs text-[var(--muted)]">{t('saas.pageFilter')}</p>
        {directory.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {directory.isError ? (
          <div className="p-5">
            <ErrorState
              message={directory.error instanceof ApiRequestError ? directory.error.message : t('common.error')}
              onRetry={() => void directory.refetch()}
              retryLabel={t('common.retry')}
            />
          </div>
        ) : null}
        {directory.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('saas.columnSubscription')}</th>
                <th>{t('saas.columnCompany')}</th>
                <th>{t('saas.columnCompanyStatus')}</th>
                <th>{t('saas.columnPlan')}</th>
                <th>{t('saas.columnPeriod')}</th>
                <th>{t('saas.columnRenewal')}</th>
                <th>{t('saas.columnStatus')}</th>
                <th><span className="sr-only">{t('saas.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const period = formatKolkata(row.current_period_end ?? row.trial_ends_at, i18n.language)
                return (
                  <tr key={row.company_id}>
                    <td>{row.subscription_id ?? <UnavailableState label={t('saas.noSubscription')} />}</td>
                    <td><Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/subscriptions/${row.company_id}`}>{row.company_name}</Link></td>
                    <td><StatusPill tone={companyTone(row.company_status)}>{t(`status.${row.company_status}`)}</StatusPill></td>
                    <td>{row.plan_name ? `${row.plan_name}${row.plan_version ? ` v${row.plan_version}` : ''}` : <UnavailableState label={t('saas.noSubscription')} />}</td>
                    <td>{period ?? <UnavailableState label={t('common.unavailable')} />}</td>
                    <td title={t('saas.renewalOff')}>{row.renewal_available ? period : <UnavailableState label={t('saas.renewalOff')} />}</td>
                    <td>
                      {row.subscription_status ? <StatusPill tone={subscriptionTone(row.subscription_status)}>{t(`saas.subStatus.${row.subscription_status}`, { defaultValue: row.subscription_status })}</StatusPill> : <UnavailableState label={t('saas.noSubscription')} />}
                    </td>
                    <td><TableRowActions label={t('saas.open')} to={`/subscriptions/${row.company_id}`} /></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        ) : null}
        {directory.data && rows.length === 0 ? <p className="px-5 py-6 text-sm text-[var(--muted)]">{t('saas.empty')}</p> : null}
      </DataTableCard>
    </div>
  )
}
