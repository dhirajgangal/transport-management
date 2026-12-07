import { useCanManagePlatform } from '@/features/auth/permissions'
import { useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listPlans } from '@/api/saas'
import { DecimalValue } from '@/components/DecimalValue'
import {
  DataTable,
  FilterBar,
  FilterSelect,
  PageHeader,
  Pagination,
  RowLink,
  rowTitle,
  SearchInput,
  UnavailableState,
} from '@/components/platform'
import { Button, EmptyState, StatusBadge } from '@/components/ui'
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
      <PageHeader
        title={t('plans.title')}
        description={t('plans.filterHint')}
        actions={(
          <>
            {canManage
              ? <Button asChild><Link to="/plans/new" data-testid="create-plan"><Plus aria-hidden="true" className="size-4" />{t('plans.create')}</Link></Button>
              : <Button type="button" data-testid="create-plan" disabled title={t('access.readOnly')}>{t('plans.create')}</Button>}
          </>
        )}
      />
      <DataTable
        title={t('plans.title')}
        note={t('plans.recordsNote')}
        loading={plans.isLoading}
        error={plans.isError ? (plans.error instanceof ApiRequestError ? plans.error.message : t('common.error')) : null}
        onRetry={() => void plans.refetch()}
        toolbar={(
          <FilterBar>
            <SearchInput
              label={t('common.search')}
              value={query}
              onChange={(event) => {
                setQuery(event.target.value)
                setPage(1)
              }}
            />
            <FilterSelect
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
          </FilterBar>
        )}
        footer={(
          <Pagination
            page={view.page}
            pages={view.pages}
            summary={`${t('common.page')} ${view.page} ${t('common.of')} ${view.pages}`}
            onPrevious={() => setPage((current) => current - 1)}
            onNext={() => setPage((current) => current + 1)}
          />
        )}
      >
        <div data-testid="plans-table">
          {plans.data && view.rows.length === 0 ? <div className="border-t border-line"><EmptyState compact title={t('plans.empty')} /></div> : null}
          {view.rows.length > 0 ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('plans.name')}</th>
                  <th className="num">{t('plans.monthly')}</th>
                  <th className="num">{t('plans.limit_vehicles')}</th>
                  <th className="num">{t('plans.limit_users')}</th>
                  <th className="num">{t('plans.subscribers')}</th>
                  <th>{t('plans.status')}</th>
                  <th className="actions"><span className="sr-only">{t('companies.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {view.rows.map((plan) => (
                  <tr key={plan.id}>
                    <td><Link className={rowTitle} to={`/plans/${plan.id}`}>{plan.name}</Link></td>
                    <td className="num"><DecimalValue value={plan.current_version?.price_monthly} currency={plan.current_version?.currency} /></td>
                    <td className="num">{plan.current_version?.limit_vehicles ?? t('plans.unlimited')}</td>
                    <td className="num">{plan.current_version?.limit_users ?? t('plans.unlimited')}</td>
                    <td className="num">{typeof plan.subscriber_count === 'number' ? plan.subscriber_count : <UnavailableState label={t('common.unavailable')} />}</td>
                    <td>
                      <StatusBadge tone={plan.status === 'active' ? 'ok' : 'neutral'}>
                        {plan.status === 'active' ? t('status.active') : t('plans.archived')}
                      </StatusBadge>
                    </td>
                    <td className="actions"><RowLink label={plan.name} to={`/plans/${plan.id}`} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : null}
        </div>
      </DataTable>
    </div>
  )
}
