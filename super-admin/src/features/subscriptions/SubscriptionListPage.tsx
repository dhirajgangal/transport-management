import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listSubscriptionDirectory, type SubscriptionDirectoryRow } from '@/api/platform'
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
import { Button, EmptyState, StatusBadge } from '@/components/ui'
import { ApiRequestError } from '@/api/errors'
import { accessDate } from '@/features/subscriptions/accessDate'
import { formatMoney } from '@/lib/decimal'
import { ACCESS_FILTERS } from '@/api/complimentary'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'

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

export function SubscriptionListPage() {
  const { t, i18n } = useTranslation()
  const [page, setPage] = useState(1)
  const [filter, setFilter] = useState('')
  const [status, setStatus] = useState<(typeof SUBSCRIPTION_STATUSES)[number]>('all')
  const [access, setAccess] = useState('all')
  const directory = useQuery({
    queryKey: ['platform-subscriptions', page, filter, status, access],
    queryFn: async ({ signal }) => (await listSubscriptionDirectory({ page, search: filter.trim(), status, access }, signal)) ?? null,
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
      <PageHeader
        title={t('saas.listTitle')}
        description={t('saas.listHelp')}
        actions={(
          <>
            <Button asChild><Link to="/subscriptions/new"><Plus aria-hidden="true" className="size-4" />{t('saas.create')}</Link></Button>
          </>
        )}
      />
      <StatGrid>
        {cards.map(([key, value]) => (
          <StatCard
            key={key}
            label={t(`saas.${key}`)}
            value={typeof value === 'number' ? value : <UnavailableState label={t('common.unavailable')} />}
            hint={key === 'active' && counts?.complimentary ? t('freeAccess.freeCount', { total: counts.complimentary, lifetime: counts.lifetime ?? 0 }) : t('saas.totalsHint')}
            testId={`subscription-total-${key}`}
          />
        ))}
      </StatGrid>
      <DataTable
        title={t('saas.listTitle')}
        note={t('saas.recordsNote')}
        loading={directory.isLoading}
        error={directory.isError ? (directory.error instanceof ApiRequestError ? directory.error.message : t('common.error')) : null}
        onRetry={() => void directory.refetch()}
        toolbar={(
          <FilterBar hint={t('saas.pageFilter')} onClear={filter || status !== 'all' || access !== 'all' ? () => { setFilter(''); setStatus('all'); setAccess('all'); setPage(1) } : undefined}>
            <SearchInput label={t('saas.searchRecords')} value={filter} onChange={(event) => { setFilter(event.target.value); setPage(1) }} />
            <FilterSelect
              label={t('saas.columnStatus')}
              value={status}
              onChange={(value) => { setStatus(value as (typeof SUBSCRIPTION_STATUSES)[number]); setPage(1) }}
              options={SUBSCRIPTION_STATUSES.map((value) => ({
                value,
                label: value === 'all' ? t('plans.allStatuses') : value === 'none' ? t('saas.noSubscription') : t(`saas.subStatus.${value}`),
              }))}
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
        {directory.data && rows.length > 0 ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('saas.columnCompany')}</th>
                <th>{t('lists.companyStatus')}</th>
                <th>{t('lists.access')}</th>
                <th>{t('saas.columnPlan')}</th>
                <th>{t('lists.expiry')}</th>
                <th className="actions"><span className="sr-only">{t('saas.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const date = accessDate(t, i18n.language, { access_type: row.access_type, period_end: row.current_period_end, trial_ends_at: row.trial_ends_at, renews: row.renewal_available })
                const subStatus = row.subscription_status ? t(`saas.subStatus.${row.subscription_status}`, { defaultValue: row.subscription_status }) : null
                const price = row.price_snapshot && !row.is_complimentary && row.subscription_id ? formatMoney(row.price_snapshot, row.currency) : null
                return (
                  <tr key={row.company_id}>
                    <td className="card-title"><Identity name={row.company_name} detail={row.subscription_id ? `${row.company_code} · #${row.subscription_id}` : row.company_code} to={`/subscriptions/${row.company_id}`} /></td>
                    <td><StatusBadge tone={companyTone(row.company_status)}>{t(`status.${row.company_status}`)}</StatusBadge></td>
                    <td>
                      {row.access_type ? <AccessBadge type={row.access_type} /> : <UnavailableState label={t('common.unavailable')} />}
                      {subStatus ? <span className="mt-0.5 block text-2xs text-muted">{subStatus}</span> : null}
                    </td>
                    <td>
                      {row.plan_name ? `${row.plan_name}${row.plan_version ? ` v${row.plan_version}` : ''}` : <span className="text-muted">—</span>}
                      {price ? <span className="block text-2xs text-muted tabular-nums">{price}</span> : null}
                    </td>
                    <td>{date ?? <span className="text-muted">—</span>}</td>
                    <td className="actions"><RowLink label={t('saas.open')} to={`/subscriptions/${row.company_id}`} /></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        ) : null}
        {directory.data && rows.length === 0 ? <div className="border-t border-line"><EmptyState compact title={t('saas.empty')} /></div> : null}
      </DataTable>
    </div>
  )
}
