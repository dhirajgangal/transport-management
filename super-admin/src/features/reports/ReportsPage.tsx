import { formatMoney } from '@/lib/decimal'
import { useMemo, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Activity, Building2, CalendarDays, Crown, FileText, Headset, RefreshCw, ScrollText, Truck, type LucideIcon } from 'lucide-react'
import { Link } from 'react-router'
import { downloadPlatformReport, platformReports } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { DataTable, FilterBar, PageHeader, Pagination, SearchInput } from '@/components/platform'
import { Button, cardStyles, DateField, ErrorState, Field, LoadingState } from '@/components/ui'
import { cn } from '@/lib/cn'
import { codeLabel } from '@/i18n/codes'

const pageSize = 8

const catalog: Array<{ key: string; hint: string; icon: LucideIcon; href?: string; to?: string; deferred?: boolean }> = [
  { key: 'lifecycle', hint: 'lifecycleHint', icon: Building2, href: '#lifecycle' },
  { key: 'subscriptions', hint: 'subscriptionsHint', icon: Crown, href: '#plans' },
  { key: 'billing', hint: 'billingHint', icon: FileText, href: '#billing' },
  { key: 'fleet', hint: 'fleetHint', icon: Truck, href: '#fleet' },
  { key: 'trips', hint: 'tripsHint', icon: CalendarDays, href: '#trips' },
  { key: 'audit', hint: 'auditHint', icon: ScrollText, to: '/audit' },
  { key: 'sync', hint: 'unavailable', icon: RefreshCw, deferred: true },
  { key: 'service', hint: 'unavailable', icon: Activity, deferred: true },
  { key: 'support', hint: 'supportHint', icon: Headset, href: '#support' },
]

function quota(used: number, limit: number | null, unlimited: string) {
  return `${used} / ${limit === null ? unlimited : limit}`
}

function money(rows: Array<{ currency: string; amount: string }> | undefined) {
  if (!rows?.length) return '0.00'
  return rows.map((row) => formatMoney(row.amount, row.currency)).join(', ')
}

export function ReportsPage() {
  const { t, i18n } = useTranslation()
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [downloading, setDownloading] = useState<'xlsx' | 'pdf' | null>(null)
  const report = useQuery({
    queryKey: ['platform-reports', from, to],
    queryFn: ({ signal }) => platformReports({ from: from || undefined, to: to || undefined }, signal),
    placeholderData: keepPreviousData,
  })
  const payload = report.data?.data
  const needle = search.trim().toLowerCase()
  const expirations = useMemo(() => {
    const rows = payload?.upcoming_period_expirations.rows ?? []
    if (!needle) return rows
    return rows.filter((row) => `${row.company_name ?? ''} ${row.plan_name ?? ''}`.toLowerCase().includes(needle))
  }, [payload, needle])
  const plans = useMemo(() => {
    const rows = payload?.plans ?? []
    if (!needle) return rows
    return rows.filter((plan) => `${plan.plan_name ?? ''} ${plan.plan_code ?? ''}`.toLowerCase().includes(needle))
  }, [payload, needle])
  const pages = Math.max(1, Math.ceil(expirations.length / pageSize))
  const visible = expirations.slice((page - 1) * pageSize, page * pageSize)

  async function download(format: 'xlsx' | 'pdf') {
    setDownloading(format)
    try {
      const blob = await downloadPlatformReport(format, { from: from || undefined, to: to || undefined })
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `platform-report.${format}`
      link.click()
      URL.revokeObjectURL(url)
    } finally {
      setDownloading(null)
    }
  }

  return (
    <div>
      <PageHeader
        title={t('reports.title')}
        description={t('reports.lead')}
        actions={(
          <>
            <Button type="button" tone="secondary" loading={downloading === 'pdf'} disabled={downloading !== null} onClick={() => void download('pdf')}>{t('reports.pdf')}</Button>
            <Button type="button" loading={downloading === 'xlsx'} disabled={downloading !== null} onClick={() => void download('xlsx')}>{t('reports.excel')}</Button>
          </>
        )}
      />
      <div className="mb-3">
        <FilterBar hint={payload ? t('dashboard.periodApplied', { from: payload.period.from, to: payload.period.to, timezone: payload.period.timezone }) : undefined}>
          <Field label={t('dashboard.rangeFrom')} className="w-full sm:w-40"><DateField value={from} onChange={(event) => { setFrom(event.target.value); setPage(1) }} /></Field>
          <Field label={t('dashboard.rangeTo')} className="w-full sm:w-40"><DateField value={to} onChange={(event) => { setTo(event.target.value); setPage(1) }} /></Field>
          <SearchInput className="self-end" label={t('common.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
        </FilterBar>
      </div>
      <div className="mb-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {catalog.map((card) => {
          const Icon = card.icon
          const body = (
            <>
              <span className="grid size-8 shrink-0 place-items-center rounded-control bg-info-soft text-info">
                <Icon aria-hidden="true" className="size-4" />
              </span>
              <span className="min-w-0 flex-1">
                <h2 className="text-base font-semibold">{t(`reports.${card.key}`)}</h2>
                <p className="text-xs text-muted">{t(`reports.${card.hint}`)}</p>
              </span>
              <span className={cn('shrink-0 text-xs font-semibold', card.deferred ? 'text-muted' : 'text-link')}>{card.deferred ? t('reports.deferred') : t('reports.open')}</span>
            </>
          )
          const className = cn(cardStyles, 'flex items-center gap-3 px-3.5 py-3')
          if (card.deferred) return <article key={card.key} className={className}>{body}</article>
          if (card.to) return <Link key={card.key} className={cn(className, 'hover:bg-hover')} to={card.to}>{body}</Link>
          return <a key={card.key} className={cn(className, 'hover:bg-hover')} href={card.href}>{body}</a>
        })}
      </div>
      {report.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {report.isError ? <ErrorState message={report.error instanceof ApiRequestError ? report.error.message : t('common.error')} onRetry={() => void report.refetch()} retryLabel={t('common.retry')} /> : null}
      {payload ? (
        <>
          <section id="lifecycle" className="mb-3 grid items-start gap-3 lg:grid-cols-2">
            <DataTable title={t('reports.lifecycle')}>
              <table className="data-table">
                <tbody>
                  <tr><td>{t('dashboard.companies')}</td><td>{payload.companies.total}</td></tr>
                  <tr><td>{t('reports.newCompanies')}</td><td>{payload.companies.new_in_period}</td></tr>
                  <tr><td>{t('dashboard.bucket.active')}</td><td>{payload.subscriptions.active}</td></tr>
                  <tr><td>{t('dashboard.bucket.complimentary')}</td><td>{payload.subscriptions.complimentary ?? 0}</td></tr>
                  <tr><td>{t('dashboard.bucket.trial')}</td><td>{payload.subscriptions.trial}</td></tr>
                  <tr><td>{t('dashboard.bucket.expired')}</td><td>{payload.subscriptions.expired}</td></tr>
                  <tr><td>{t('dashboard.bucket.cancelled')}</td><td>{payload.subscriptions.cancelled}</td></tr>
                </tbody>
              </table>
            </DataTable>
            <DataTable title={t('reports.growth')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.month')}</th><th>{t('reports.newCompanies')}</th></tr></thead>
                <tbody>
                  {payload.company_growth.points.map((point) => <tr key={point.month}><td>{point.month}</td><td>{point.count}</td></tr>)}
                </tbody>
              </table>
            </DataTable>
          </section>
          <section id="billing" className="mb-3 grid items-start gap-3 lg:grid-cols-2">
            <DataTable title={t('reports.mrr')}>
              <p className="border-t border-line px-4 py-2.5 text-xl font-bold tabular-nums">{money(payload.revenue.contracted_mrr)}</p>
              <table className="data-table">
                <thead><tr><th>{t('reports.plan')}</th><th>{t('reports.amount')}</th></tr></thead>
                <tbody>
                  {(payload.revenue.mrr_by_plan ?? []).map((plan) => <tr key={plan.plan_name}><td>{plan.plan_name}</td><td>{money(plan.amounts)}</td></tr>)}
                </tbody>
              </table>
            </DataTable>
            <DataTable title={t('reports.outstanding')}>
              <table className="data-table">
                <tbody>
                  <tr><td>{t('reports.outstanding')}</td><td>{money(payload.revenue.outstanding_invoices)}</td></tr>
                  <tr><td>{t('reports.pending')}</td><td>{money(payload.revenue.pending_invoices)}</td></tr>
                </tbody>
              </table>
              <table className="data-table">
                <thead><tr><th>{t('reports.month')}</th><th>{t('reports.paid')}</th></tr></thead>
                <tbody>
                  {(payload.revenue.paid_by_month?.points ?? []).map((point) => <tr key={point.month}><td>{point.month}</td><td>{money(point.amounts)}</td></tr>)}
                </tbody>
              </table>
            </DataTable>
          </section>
          <section id="plans" className="mb-3">
            <DataTable title={t('reports.subscriptions')} note={t('usage.reportNote')}>
              <table className="data-table">
                <thead>
                  <tr>
                    <th>{t('reports.plan')}</th><th>{t('reports.subscriptionsCol')}</th><th>{t('dashboard.bucket.active')}</th>
                    <th>{t('reports.vehicles')}</th><th>{t('reports.drivers')}</th><th>{t('reports.users')}</th>
                  </tr>
                </thead>
                <tbody>
                  {plans.map((plan) => (
                    <tr key={plan.plan_id}>
                      <td>{plan.plan_name}</td><td>{plan.subscriptions}</td><td>{plan.active}</td>
                      <td>{quota(plan.usage.vehicles, plan.limits.vehicles, t('reports.unlimited'))}</td>
                      <td>{quota(plan.usage.drivers, plan.limits.drivers, t('reports.unlimited'))}</td>
                      <td>{quota(plan.usage.users, plan.limits.users, t('reports.unlimited'))}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </DataTable>
          </section>
          <section className="mb-3">
            <DataTable
              title={t('reports.expirations')}
              footer={(
                <Pagination
                  page={page}
                  pages={pages}
                  summary={t('companies.showing', { from: expirations.length === 0 ? 0 : (page - 1) * pageSize + 1, to: Math.min(page * pageSize, expirations.length), total: expirations.length })}
                  onPrevious={() => setPage((current) => Math.max(1, current - 1))}
                  onNext={() => setPage((current) => Math.min(pages, current + 1))}
                />
              )}
            >
              <table className="data-table">
                <thead><tr><th>{t('reports.company')}</th><th>{t('reports.plan')}</th><th>{t('reports.kind')}</th><th>{t('reports.ends')}</th></tr></thead>
                <tbody>
                  {visible.map((row) => <tr key={row.subscription_id}><td>{row.company_name}</td><td>{row.plan_name}</td><td>{codeLabel(row.kind, i18n.language)}</td><td>{row.ends_at?.slice(0, 10)}</td></tr>)}
                </tbody>
              </table>
            </DataTable>
          </section>
          <section className="mb-3 grid items-start gap-3 lg:grid-cols-3">
            <div id="fleet"><DataTable title={t('reports.fleet')}>
              <table className="data-table"><tbody>
                <tr><td>{t('reports.vehicles')}</td><td>{payload.operations.fleet.vehicles}</td></tr>
                <tr><td>{t('reports.drivers')}</td><td>{payload.operations.fleet.drivers}</td></tr>
              </tbody></table>
            </DataTable></div>
            <div id="trips"><DataTable title={t('reports.trips')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.status')}</th><th>{t('reports.count')}</th></tr></thead>
                <tbody>{payload.operations.trips.map((row) => <tr key={row.status}><td>{codeLabel(row.status, i18n.language)}</td><td>{row.count}</td></tr>)}</tbody>
              </table>
            </DataTable></div>
            <div id="support"><DataTable title={t('reports.support')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.status')}</th><th>{t('reports.count')}</th></tr></thead>
                <tbody>{payload.operations.support.map((row) => <tr key={row.status}><td>{codeLabel(row.status, i18n.language)}</td><td>{row.count}</td></tr>)}</tbody>
              </table>
            </DataTable></div>
          </section>
        </>
      ) : null}
    </div>
  )
}
