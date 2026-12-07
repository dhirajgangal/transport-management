import { useCanManagePlatform } from '@/features/auth/permissions'
import {
  Building2,
  CheckCircle2,
  Clock3,
  PauseCircle,
  Plus,
} from 'lucide-react'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listCompanies } from '@/api/companies'
import { companyStatusCounts, companySummaries } from '@/api/platform'
import { accessDate } from '@/features/subscriptions/accessDate'
import { ACCESS_FILTERS } from '@/api/complimentary'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import type { Company } from '@/api/types'
import {
  DataTable,
  FilterBar,
  FilterSelect,
  Identity,
  PageHeader,
  Pagination,
  RowLink,
  SearchInput,
  StatCard,
  StatGrid,
  UnavailableState,
} from '@/components/platform'
import { Button, EmptyState, Skeleton, StatusBadge } from '@/components/ui'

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
  const [access, setAccess] = useState('all')
  const query = useQuery({
    queryKey: ['companies', page, filter, status, access],
    queryFn: ({ signal }) => listCompanies({ page, perPage: 20, search: filter, status, access }, signal),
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
  const rows = query.data?.data.companies ?? []
  const total = query.isSuccess ? query.data.meta.total : undefined
  const perPage = query.data?.meta.per_page ?? 20
  const pages = Math.max(1, Math.ceil((total ?? 0) / perPage))
  const from = !total ? 0 : (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total ?? 0)

  const unavailable = <UnavailableState label={t('common.unavailable')} />
  const count = (value: number | undefined) => (typeof value === 'number' ? value : unavailable)

  return (
    <div>
      <PageHeader
        title={t('companies.title')}
        description={t('companies.description')}
        actions={(
          <>
            {canManage
              ? <Button asChild><Link to="/companies/new"><Plus aria-hidden="true" className="size-4" />{t('companies.create')}</Link></Button>
              : <Button type="button" disabled title={t('access.readOnly')}>{t('companies.create')}</Button>}
          </>
        )}
      />
      <StatGrid>
        <StatCard label={t('companies.kpiTotal')} value={typeof counts.data?.data.companies.total === 'number' ? counts.data.data.companies.total : query.isLoading ? <Skeleton className="h-7 w-12" /> : unavailable} hint={t('companies.kpiTotalHint')} icon={Building2} />
        <StatCard label={t('companies.kpiActive')} value={count(counts.data?.data.companies.active)} hint={t('companies.kpiMissing')} icon={CheckCircle2} />
        <StatCard label={t('companies.kpiTrial')} value={count(counts.data?.data.companies.trial)} hint={t('companies.kpiMissing')} icon={Clock3} />
        <StatCard label={t('companies.kpiSuspended')} value={count(counts.data?.data.companies.suspended)} hint={t('companies.kpiMissing')} icon={PauseCircle} />
      </StatGrid>
      <DataTable
        title={t('companies.title')}
        note={t('companies.recordsNote')}
        loading={query.isLoading}
        error={query.isError ? (query.error instanceof ApiRequestError ? query.error.message : t('common.error')) : null}
        onRetry={() => { void query.refetch(); void counts.refetch() }}
        toolbar={(
          <FilterBar hint={t('companies.searchHint')} onClear={filter || status !== 'all' || access !== 'all' ? () => { setFilter(''); setStatus('all'); setAccess('all'); setPage(1) } : undefined}>
            <SearchInput label={t('companies.searchPlaceholder')} value={filter} onChange={(event) => { setFilter(event.target.value); setPage(1) }} />
            <FilterSelect
              label={t('lists.companyStatus')}
              value={status}
              onChange={(value) => { setStatus(value); setPage(1) }}
              options={[
                { value: 'all', label: t('plans.allStatuses') },
                { value: 'trial', label: t('status.trial') },
                { value: 'active', label: t('status.active') },
                { value: 'suspended', label: t('status.suspended') },
                { value: 'expired', label: t('status.expired') },
              ]}
            />
            <FilterSelect
              label={t('freeAccess.filter')}
              value={access}
              onChange={(value) => { setAccess(value); setPage(1) }}
              options={[
                { value: 'all', label: t('freeAccess.allAccess') },
                ...ACCESS_FILTERS.map((value) => ({ value, label: t(`freeAccess.access.${value}`) })),
              ]}
            />
          </FilterBar>
        )}
        footer={typeof total === 'number' && (
          <Pagination
            page={page}
            pages={pages}
            summary={t('companies.showing', { from, to, total })}
            onPrevious={() => setPage((current) => current - 1)}
            onNext={() => setPage((current) => current + 1)}
          />
        )}
      >
        {query.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('companies.columnCompany')}</th>
                <th>{t('lists.companyStatus')}</th>
                <th>{t('lists.access')}</th>
                <th>{t('companies.planColumn')}</th>
                <th className="num">{t('companies.members')}</th>
                <th>{t('lists.expiry')}</th>
                <th className="actions"><span className="sr-only">{t('companies.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? <tr><td colSpan={7}><EmptyState compact title={t('companies.empty')} /></td></tr> : null}
              {rows.map((company) => {
                const summary = summaries.data ? summaryById.get(company.id) : undefined
                const date = summary ? accessDate(t, i18n.language, summary) : null
                return (
                  <tr key={company.id}>
                    <td className="card-title"><Identity name={company.name} detail={company.code} to={`/companies/${company.id}`} /></td>
                    <td><StatusBadge tone={toneFor(company.status)}>{t(`status.${company.status}`)}</StatusBadge></td>
                    <td>{summary?.access_type ? <AccessBadge type={summary.access_type} /> : unavailable}</td>
                    <td>{summary ? (summary.plan_name ?? <span className="text-muted">—</span>) : unavailable}</td>
                    <td className="num card-hide">{summary ? summary.member_count : unavailable}</td>
                    <td>{summary ? (date ?? <span className="text-muted">—</span>) : unavailable}</td>
                    <td className="actions"><RowLink label={t('companies.open')} to={`/companies/${company.id}`} /></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        ) : null}
      </DataTable>
    </div>
  )
}
