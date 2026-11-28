import { useCanManagePlatform } from '@/features/auth/permissions'
import { useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listPlans } from '@/api/saas'
import { DecimalValue } from '@/components/DecimalValue'
import {
  DataTableCard,
  DateRangeFilter,
  FilterButton,
  PlatformPageHeader,
  SearchField,
  StatusFilter,
  StatusPill,
  TablePagination,
  TableRowActions,
  TableToolbar,
  UnavailableState,
} from '@/components/platform'
import { Button, EmptyState, ErrorState, Skeleton } from '@/components/ui'
import { PAGE_SIZE, filterPlans, paginate } from '@/features/plans/entitlements'

export function PlanListPage() {
  const { t } = useTranslation()
  const canManage = useCanManagePlatform()
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState<'all' | 'active' | 'archived'>('all')
  const [page, setPage] = useState(1)
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const filtered = useMemo(
    () => filterPlans(plans.data?.data.plans ?? [], query, status),
    [plans.data, query, status],
  )
  const view = paginate(filtered, page, PAGE_SIZE)

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('plans.eyebrow')}
        title={t('plans.title')}
        designGu={t('plans.subtitle')}
        description={t('plans.filterHint')}
        actions={(
          <>
            {canManage
              ? <Button asChild><Link to="/plans/new" data-testid="create-plan">{t('plans.create')}</Link></Button>
              : <Button type="button" data-testid="create-plan" disabled title={t('access.readOnly')}>{t('plans.create')}</Button>}
            <Button type="button" tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]" disabled title={t('plans.exportOff')}>{t('common.export')}</Button>
          </>
        )}
      />
      <DataTableCard
        title={t('plans.title')}
        note={t('plans.recordsNote')}
        toolbar={(
          <TableToolbar>
            <SearchField
              label={t('common.search')}
              value={query}
              onChange={(event) => {
                setQuery(event.target.value)
                setPage(1)
              }}
            />
            <StatusFilter
              label={t('plans.status')}
              value={status}
              onChange={(value) => {
                setStatus(value as 'all' | 'active' | 'archived')
                setPage(1)
              }}
              options={[
                { value: 'all', label: t('plans.allStatuses') },
                { value: 'active', label: t('status.active') },
                { value: 'archived', label: t('plans.archived') },
              ]}
            />
            <DateRangeFilter label={t('common.dateRange')} reason={t('plans.dateOff')} />
            <FilterButton label={t('common.filters')} reason={t('plans.filtersOff')} />
          </TableToolbar>
        )}
        footer={(
          <TablePagination
            page={view.page}
            pages={view.pages}
            previousLabel={t('common.previous')}
            nextLabel={t('common.next')}
            summary={`${t('common.page')} ${view.page} ${t('common.of')} ${view.pages}`}
            onPrevious={() => setPage((current) => current - 1)}
            onNext={() => setPage((current) => current + 1)}
          />
        )}
      >
        <div data-testid="plans-table">
          {plans.isLoading ? <Skeleton className="m-5 h-40" /> : null}
          {plans.isError ? (
            <div className="p-5">
              <ErrorState
                message={plans.error instanceof ApiRequestError ? plans.error.message : t('common.error')}
                onRetry={() => void plans.refetch()}
                retryLabel={t('common.retry')}
              />
            </div>
          ) : null}
          {plans.data && view.rows.length === 0 ? <div className="p-5"><EmptyState title={t('plans.empty')} /></div> : null}
          {view.rows.length > 0 ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('plans.name')}</th>
                  <th>{t('plans.monthly')}</th>
                  <th>{t('plans.limit_vehicles')}</th>
                  <th>{t('plans.limit_users')}</th>
                  <th>{t('plans.subscribers')}</th>
                  <th>{t('plans.status')}</th>
                  <th><span className="sr-only">{t('companies.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {view.rows.map((plan) => (
                  <tr key={plan.id}>
                    <td><Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/plans/${plan.id}`}>{plan.name}</Link></td>
                    <td><DecimalValue value={plan.current_version?.price_monthly} currency={plan.current_version?.currency} /></td>
                    <td>{plan.current_version?.limit_vehicles ?? t('plans.unlimited')}</td>
                    <td>{plan.current_version?.limit_users ?? t('plans.unlimited')}</td>
                    <td>{typeof plan.subscriber_count === 'number' ? plan.subscriber_count : <UnavailableState label={t('common.unavailable')} />}</td>
                    <td>
                      <StatusPill tone={plan.status === 'active' ? 'ok' : 'neutral'}>
                        {plan.status === 'active' ? t('status.active') : t('plans.archived')}
                      </StatusPill>
                    </td>
                    <td><TableRowActions label={plan.name} to={`/plans/${plan.id}`} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : null}
        </div>
      </DataTableCard>
    </div>
  )
}
