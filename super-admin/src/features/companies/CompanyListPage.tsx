import { useCanManagePlatform } from '@/features/auth/permissions'
import {
  Building2,
  CheckCircle2,
  Clock3,
  PauseCircle,
} from 'lucide-react'
import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listCompanies } from '@/api/companies'
import { companyStatusCounts, companySummaries } from '@/api/platform'
import { formatKolkata } from '@/lib/datetime'
import type { Company } from '@/api/types'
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

function toneFor(status: Company['status']): 'ok' | 'warn' | 'bad' {
  if (status === 'active') return 'ok'
  if (status === 'suspended' || status === 'expired') return 'bad'
  return 'warn'
}

export function CompanyListPage() {
  const { t, i18n } = useTranslation()
  const canManage = useCanManagePlatform()
  const [page, setPage] = useState(1)
  const [filter, setFilter] = useState('')
  const [status, setStatus] = useState('all')
  const query = useQuery({
    queryKey: ['companies', page, 20],
    queryFn: ({ signal }) => listCompanies(page, 20, signal),
  })
  const loadedIds = (query.data?.data.companies ?? []).map((company) => company.id)
  const summaries = useQuery({
    queryKey: ['company-summaries', loadedIds],
    queryFn: async ({ signal }) => (await companySummaries(loadedIds, signal)) ?? null,
    enabled: loadedIds.length > 0,
  })
  const counts = useQuery({
    queryKey: ['company-status-counts'],
    queryFn: async ({ signal }) => (await companyStatusCounts(signal)) ?? null,
  })
  const summaryById = new Map((summaries.data?.data.summaries ?? []).map((row) => [row.company_id, row]))
  const rows = useMemo(() => {
    const companies = query.data?.data.companies ?? []
    const needle = filter.trim().toLowerCase()
    return companies.filter((company) => {
      const matchesText = needle === '' || [company.name, company.code, company.city ?? ''].some((value) => value.toLowerCase().includes(needle))
      const matchesStatus = status === 'all' || company.status === status
      return matchesText && matchesStatus
    })
  }, [filter, query.data, status])
  const total = query.isSuccess ? query.data.meta.total : undefined
  const perPage = query.data?.meta.per_page ?? 20
  const pages = Math.max(1, Math.ceil((total ?? 0) / perPage))
  const from = !total ? 0 : (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total ?? 0)

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('companies.eyebrow')}
        title={t('companies.title')}
        designGu={t('companies.subtitle')}
        description={t('companies.description')}
        actions={(
          <>
            {canManage
              ? <Button asChild><Link to="/companies/new">{t('companies.create')}</Link></Button>
              : <Button type="button" disabled title={t('access.readOnly')}>{t('companies.create')}</Button>}
            <Button type="button" tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]" disabled title={t('companies.exportOff')}>{t('common.export')}</Button>
          </>
        )}
      />
      <KpiGrid>
        <CompactKpiCard label={t('companies.kpiTotal')} value={query.isLoading ? <Skeleton className="h-7 w-12" /> : total ?? <UnavailableState label={t('common.unavailable')} />} hint={t('companies.kpiTotalHint')} icon={<Building2 size={16} />} />
        <CompactKpiCard label={t('companies.kpiActive')} value={typeof counts.data?.data.companies.active === 'number' ? counts.data.data.companies.active : <UnavailableState label={t('common.unavailable')} />} hint={t('companies.kpiMissing')} icon={<CheckCircle2 size={16} />} />
        <CompactKpiCard label={t('companies.kpiTrial')} value={typeof counts.data?.data.companies.trial === 'number' ? counts.data.data.companies.trial : <UnavailableState label={t('common.unavailable')} />} hint={t('companies.kpiMissing')} icon={<Clock3 size={16} />} />
        <CompactKpiCard label={t('companies.kpiSuspended')} value={typeof counts.data?.data.companies.suspended === 'number' ? counts.data.data.companies.suspended : <UnavailableState label={t('common.unavailable')} />} hint={t('companies.kpiMissing')} icon={<PauseCircle size={16} />} />
      </KpiGrid>
      <DataTableCard
        title={t('companies.title')}
        note={t('companies.recordsNote')}
        toolbar={(
          <TableToolbar>
            <SearchField label={t('common.search')} value={filter} onChange={(event) => setFilter(event.target.value)} />
            <StatusFilter
              label={t('companies.status')}
              value={status}
              onChange={setStatus}
              options={[
                { value: 'all', label: t('plans.allStatuses') },
                { value: 'trial', label: t('status.trial') },
                { value: 'active', label: t('status.active') },
                { value: 'suspended', label: t('status.suspended') },
                { value: 'expired', label: t('status.expired') },
              ]}
            />
            <DateRangeFilter label={t('common.dateRange')} reason={t('companies.dateOff')} />
            <FilterButton label={t('common.filters')} reason={t('companies.filtersOff')} />
          </TableToolbar>
        )}
        footer={typeof total === 'number' && (
          <TablePagination
            page={page}
            pages={pages}
            previousLabel={t('common.previous')}
            nextLabel={t('common.next')}
            summary={t('companies.showing', { from, to, total })}
            onPrevious={() => setPage((current) => current - 1)}
            onNext={() => setPage((current) => current + 1)}
          />
        )}
      >
        <p className="px-5 pb-2 text-xs text-[var(--muted)]">{t('companies.loadedNote')}</p>
        {query.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {query.isError ? (
          <div className="p-5">
            <ErrorState
              message={query.error instanceof ApiRequestError ? query.error.message : t('common.error')}
              onRetry={() => void query.refetch()}
              retryLabel={t('common.retry')}
            />
          </div>
        ) : null}
        {query.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('companies.columnCompany')}</th>
                <th>{t('companies.columnId')}</th>
                <th>{t('companies.planColumn')}</th>
                <th>{t('companies.members')}</th>
                <th>{t('companies.status')}</th>
                <th>{t('companies.renewal')}</th>
                <th><span className="sr-only">{t('companies.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((company) => {
                const summary = summaries.data ? summaryById.get(company.id) : undefined
                return (
                <tr key={company.id}>
                  <td><Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/companies/${company.id}`}>{company.name}</Link></td>
                  <td>{company.code}</td>
                  <td>{summary ? (summary.plan_name ?? t('saas.noSubscription')) : <UnavailableState label={t('common.unavailable')} />}</td>
                  <td>{summary ? summary.member_count : <UnavailableState label={t('common.unavailable')} />}</td>
                  <td><StatusPill tone={toneFor(company.status)}>{t(`status.${company.status}`)}</StatusPill></td>
                  <td>{summary ? (formatKolkata(summary.period_end ?? summary.trial_ends_at, i18n.language) ?? t('saas.noSubscription')) : <UnavailableState label={t('common.unavailable')} />}</td>
                  <td><TableRowActions label={t('companies.open')} to={`/companies/${company.id}`} /></td>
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
