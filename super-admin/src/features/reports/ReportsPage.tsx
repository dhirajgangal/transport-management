import { useMemo, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Activity, Building2, CalendarDays, Crown, FileText, Headset, RefreshCw, ScrollText, Truck, type LucideIcon } from 'lucide-react'
import { Link } from 'react-router'
import { downloadPlatformReport, platformReports } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { DataTableCard, PlatformPageHeader, TablePagination } from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'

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
  return rows.map((row) => `${row.currency} ${row.amount}`).join(', ')
}

export function ReportsPage() {
  const { t } = useTranslation()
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
      <PlatformPageHeader
        eyebrow={t('reports.eyebrow')}
        title={t('reports.title')}
        designGu={t('reports.subtitle')}
        description={t('reports.lead')}
        actions={(
          <>
            <Button type="button" disabled={downloading !== null} onClick={() => void download('xlsx')}>{t('reports.excel')}</Button>
            <Button type="button" tone="ghost" disabled={downloading !== null} onClick={() => void download('pdf')}>{t('reports.pdf')}</Button>
          </>
        )}
      />
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-xs text-[var(--muted)]">
          {t('dashboard.rangeFrom')}
          <input className="mt-1 block rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-[13px]" type="date" value={from} onChange={(event) => { setFrom(event.target.value); setPage(1) }} />
        </label>
        <label className="text-xs text-[var(--muted)]">
          {t('dashboard.rangeTo')}
          <input className="mt-1 block rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-[13px]" type="date" value={to} onChange={(event) => { setTo(event.target.value); setPage(1) }} />
        </label>
        <label className="text-xs text-[var(--muted)]">
          {t('common.search')}
          <input className="mt-1 block rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-[13px]" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
        </label>
        {payload ? <p className="text-xs text-[var(--muted)]">{t('dashboard.periodApplied', { from: payload.period.from, to: payload.period.to, timezone: payload.period.timezone })}</p> : null}
      </div>
      <div className="mb-4 grid gap-3.5 md:grid-cols-3">
        {catalog.map((card) => {
          const Icon = card.icon
          const body = (
            <>
              <span className="grid h-9 w-9 place-items-center rounded-[10px] bg-[#e8f1ff] text-primary dark:bg-[#173454]">
                <Icon aria-hidden="true" size={16} />
              </span>
              <h2 className="mt-3 text-[16px] font-bold">{t(`reports.${card.key}`)}</h2>
              <p className="mt-1 text-[13px] text-[var(--muted)]">{t(`reports.${card.hint}`)}</p>
              <p className="mt-3 text-[13px] font-semibold text-primary">{card.deferred ? t('reports.deferred') : t('reports.open')}</p>
            </>
          )
          const className = 'rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4'
          if (card.deferred) return <article key={card.key} className={className}>{body}</article>
          if (card.to) return <Link key={card.key} className={className} to={card.to}>{body}</Link>
          return <a key={card.key} className={className} href={card.href}>{body}</a>
        })}
      </div>
      {report.isLoading ? <Skeleton className="h-40" /> : null}
      {report.isError ? <ErrorState message={report.error instanceof ApiRequestError ? report.error.message : t('common.error')} onRetry={() => void report.refetch()} retryLabel={t('common.retry')} /> : null}
      {payload ? (
        <>
          <section id="lifecycle" className="mb-4 grid gap-3.5 lg:grid-cols-2">
            <DataTableCard title={t('reports.lifecycle')}>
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
            </DataTableCard>
            <DataTableCard title={t('reports.growth')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.month')}</th><th>{t('reports.newCompanies')}</th></tr></thead>
                <tbody>
                  {payload.company_growth.points.map((point) => <tr key={point.month}><td>{point.month}</td><td>{point.count}</td></tr>)}
                </tbody>
              </table>
            </DataTableCard>
          </section>
          <section id="billing" className="mb-4 grid gap-3.5 lg:grid-cols-2">
            <DataTableCard title={t('reports.mrr')}>
              <p className="px-4 py-3 text-[13px]">{money(payload.revenue.contracted_mrr)}</p>
              <table className="data-table">
                <thead><tr><th>{t('reports.plan')}</th><th>{t('reports.amount')}</th></tr></thead>
                <tbody>
                  {(payload.revenue.mrr_by_plan ?? []).map((plan) => <tr key={plan.plan_name}><td>{plan.plan_name}</td><td>{money(plan.amounts)}</td></tr>)}
                </tbody>
              </table>
            </DataTableCard>
            <DataTableCard title={t('reports.outstanding')}>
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
            </DataTableCard>
          </section>
          <section id="plans" className="mb-4">
            <DataTableCard title={t('reports.subscriptions')}>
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
            </DataTableCard>
          </section>
          <section className="mb-4">
            <DataTableCard
              title={t('reports.expirations')}
              footer={(
                <TablePagination
                  page={page}
                  pages={pages}
                  previousLabel={t('common.previous')}
                  nextLabel={t('common.next')}
                  summary={t('companies.showing', { from: expirations.length === 0 ? 0 : (page - 1) * pageSize + 1, to: Math.min(page * pageSize, expirations.length), total: expirations.length })}
                  onPrevious={() => setPage((current) => Math.max(1, current - 1))}
                  onNext={() => setPage((current) => Math.min(pages, current + 1))}
                />
              )}
            >
              <table className="data-table">
                <thead><tr><th>{t('reports.company')}</th><th>{t('reports.plan')}</th><th>{t('reports.kind')}</th><th>{t('reports.ends')}</th></tr></thead>
                <tbody>
                  {visible.map((row) => <tr key={row.subscription_id}><td>{row.company_name}</td><td>{row.plan_name}</td><td>{row.kind}</td><td>{row.ends_at?.slice(0, 10)}</td></tr>)}
                </tbody>
              </table>
            </DataTableCard>
          </section>
          <section className="mb-4 grid gap-3.5 lg:grid-cols-3">
            <div id="fleet"><DataTableCard title={t('reports.fleet')}>
              <table className="data-table"><tbody>
                <tr><td>{t('reports.vehicles')}</td><td>{payload.operations.fleet.vehicles}</td></tr>
                <tr><td>{t('reports.drivers')}</td><td>{payload.operations.fleet.drivers}</td></tr>
              </tbody></table>
            </DataTableCard></div>
            <div id="trips"><DataTableCard title={t('reports.trips')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.status')}</th><th>{t('reports.count')}</th></tr></thead>
                <tbody>{payload.operations.trips.map((row) => <tr key={row.status}><td>{row.status}</td><td>{row.count}</td></tr>)}</tbody>
              </table>
            </DataTableCard></div>
            <div id="support"><DataTableCard title={t('reports.support')}>
              <table className="data-table">
                <thead><tr><th>{t('reports.status')}</th><th>{t('reports.count')}</th></tr></thead>
                <tbody>{payload.operations.support.map((row) => <tr key={row.status}><td>{row.status}</td><td>{row.count}</td></tr>)}</tbody>
              </table>
            </DataTableCard></div>
          </section>
        </>
      ) : null}
    </div>
  )
}
