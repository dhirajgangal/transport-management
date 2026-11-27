import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listCompanies } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { DataTableCard, PlatformPageHeader, TablePagination, TableRowActions } from '@/components/platform'
import { ErrorState, Skeleton } from '@/components/ui'

export function BillingIndexPage() {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const companies = useQuery({
    queryKey: ['companies', page, 20],
    queryFn: ({ signal }) => listCompanies(page, 20, signal),
  })
  const total = companies.data?.meta.total ?? 0
  const perPage = companies.data?.meta.per_page ?? 20
  const pages = Math.max(1, Math.ceil(total / perPage))
  const from = total === 0 ? 0 : (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total)

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('billing.indexTitle')}
        designGu={t('billing.indexGu')}
        description={t('billing.indexHelp')}
      />
      <DataTableCard
        title={t('billing.indexTitle')}
        note={t('billing.providerOff')}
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
        {companies.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {companies.isError ? (
          <div className="p-5">
            <ErrorState
              message={companies.error instanceof ApiRequestError ? companies.error.message : t('common.error')}
              onRetry={() => void companies.refetch()}
              retryLabel={t('common.retry')}
            />
          </div>
        ) : null}
        {companies.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('companies.name')}</th>
                <th>{t('companies.code')}</th>
                <th><span className="sr-only">{t('billing.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {companies.data.data.companies.map((company) => (
                <tr key={company.id}>
                  <td><Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/subscriptions/${company.id}/billing`}>{company.name}</Link></td>
                  <td>{company.code}</td>
                  <td><TableRowActions label={t('billing.open')} to={`/subscriptions/${company.id}/billing`} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
      </DataTableCard>
    </div>
  )
}
