import { Building2, CalendarClock, CircleDollarSign, LineChart } from 'lucide-react'
import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { fetchHealth } from '@/api/health'
import { listCompanies } from '@/api/companies'
import { platformDashboard, type DashboardPayload, type MoneyAmount } from '@/api/platform'
import { UnavailableChart } from '@/components/UnavailableChart'
import {
  CompactKpiCard,
  DashboardChartCard,
  DataTableCard,
  KpiGrid,
  DeferredNote,
  PlatformPageHeader,
  UnavailableState,
} from '@/components/platform'
import { ErrorState, Skeleton } from '@/components/ui'
import { ApiRequestError } from '@/api/errors'
import { formatBusinessDate, formatKolkata } from '@/lib/datetime'

const sliceColors = ['#059669', '#1264E8', '#38BDF8', '#B45309', '#BE123C', '#64748B', '#101E34']

function moneyLabel(rows: MoneyAmount[]): string | null {
  if (rows.length === 0) return null
  return rows.map((row) => `${row.currency} ${row.amount}`).join(' · ')
}

function amountOf(rows: MoneyAmount[] | undefined): number {
  const row = rows?.find((item) => item.currency === 'INR') ?? rows?.[0]
  return row ? Number(row.amount) : 0
}

function moneyOf(rows: MoneyAmount[] | undefined): string {
  if (!rows || rows.length === 0) return '0.00'
  return rows.map((row) => `${row.currency} ${row.amount}`).join(' · ')
}

function GrowthBars({ points }: { points: DashboardPayload['growth']['points'] }) {
  const max = Math.max(...points.map((point) => point.count), 1)
  return (
    <div className="flex h-44 items-end gap-2" data-testid="growth-chart">
      {points.map((point) => (
        <div key={point.month} className="flex min-w-0 flex-1 flex-col items-center gap-1">
          <span className="text-xs tabular-nums">{point.count}</span>
          <div className="w-full rounded-t bg-primary" style={{ height: `${Math.max(4, (point.count / max) * 112)}px` }} />
          <span className="text-[10px] text-[var(--muted)]">{point.month}</span>
        </div>
      ))}
    </div>
  )
}

function LifecycleDonut({ subscriptions }: { subscriptions: DashboardPayload['subscriptions'] }) {
  const { t } = useTranslation()
  const parts = [
    ['active', subscriptions.active],
    ['complimentary', subscriptions.complimentary ?? 0],
    ['trial', subscriptions.trial],
    ['expired', subscriptions.expired],
    ['cancelled', subscriptions.cancelled],
    ['pending_payment', subscriptions.pending_payment],
    ['past_due', subscriptions.past_due],
    ['suspended', subscriptions.suspended],
    ['none', subscriptions.none],
  ] as const
  const required = new Set(['active', 'trial', 'expired', 'cancelled'])
  const total = parts.reduce((sum, [, value]) => sum + value, 0)
  if (total === 0) return <p className="py-8 text-sm text-[var(--muted)]">{t('dashboard.chartMissing')}</p>
  let cursor = 0
  const stops = parts.filter(([, value]) => value > 0).map(([, value], index) => {
    const start = cursor
    cursor += (value / total) * 100
    return `${sliceColors[index % sliceColors.length]} ${start}% ${cursor}%`
  })
  return (
    <div className="flex items-center gap-4 py-2" data-testid="lifecycle-chart">
      <div className="grid h-28 w-28 shrink-0 place-items-center rounded-full" style={{ background: `conic-gradient(${stops.join(', ')})` }}>
        <div className="grid h-16 w-16 place-items-center rounded-full bg-[var(--surface)] text-sm font-semibold">{total}</div>
      </div>
      <ul className="min-w-0 space-y-1 text-xs">
        {parts.filter(([key, value]) => value > 0 || required.has(key)).map(([key, value]) => (
          <li key={key} className="flex justify-between gap-3">
            <span>{t(`dashboard.bucket.${key}`)}</span>
            <span className="tabular-nums">{value}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

export function DashboardPage() {
  const { t, i18n } = useTranslation()
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const companies = useQuery({
    queryKey: ['companies', 1, 1],
    queryFn: ({ signal }) => listCompanies({ page: 1, perPage: 1 }, signal),
  })
  const health = useQuery({
    queryKey: ['health'],
    queryFn: ({ signal }) => fetchHealth(signal),
  })
  const dashboard = useQuery({
    queryKey: ['platform-dashboard', from, to],
    queryFn: async ({ signal }) => (await platformDashboard({ from: from || undefined, to: to || undefined }, signal)) ?? null,
    placeholderData: keepPreviousData,
  })
  const payload = dashboard.data?.data
  const revenue = payload ? moneyLabel(payload.revenue.contracted_mrr) : null
  const expirations = payload?.upcoming_period_expirations
  // The server resolves the range it actually used, including defaults when no dates are chosen.
  const periodFrom = formatBusinessDate(payload?.period?.from, i18n.language)
  const periodTo = formatBusinessDate(payload?.period?.to, i18n.language)
  const period = periodFrom && periodTo ? { from: periodFrom, to: periodTo } : null
  // Read defensively: an older or partial response must not break the whole dashboard.
  const runtime = payload?.runtime as DashboardPayload['runtime'] | undefined

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('dashboard.eyebrow')}
        title={t('dashboard.title')}
        designGu={t('dashboard.subtitle')}
        description={t('dashboard.lead')}
        actions={<DeferredNote label={t('common.export')} reason={t('dashboard.revenueMissing')} />}
      />
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-xs text-[var(--muted)]">
          {t('dashboard.rangeFrom')}
          <input className="mt-1 block rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-sm text-[var(--ink)]" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
        </label>
        <label className="text-xs text-[var(--muted)]">
          {t('dashboard.rangeTo')}
          <input className="mt-1 block rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1 text-sm text-[var(--ink)]" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
        </label>
        {/* Before the dashboard loads, the approved baseline sentence stays. Once loaded, the server's runtime settings decide it. */}
        <p className="text-xs text-[var(--muted)]" data-testid="gateway-state">{runtime?.live_gateway_enabled ? t('dashboard.gatewayOn') : t('dashboard.gatewayOff')}</p>
        {payload ? (
          <>
            {runtime ? <p className="text-xs text-[var(--muted)]" data-testid="renewal-charges">{runtime.automatic_renewal_charges_enabled ? t('dashboard.renewalChargesOn') : t('dashboard.renewalChargesOff')}</p> : null}
            <p className="text-xs text-[var(--muted)]" data-testid="dashboard-period">{period
              ? t('dashboard.periodApplied', { from: period.from, to: period.to, timezone: payload.period?.timezone ?? 'Asia/Kolkata' })
              : t('dashboard.periodUnknown')}</p>
          </>
        ) : null}
      </div>
      <KpiGrid>
        <CompactKpiCard
          label={t('dashboard.companies')}
          hint={payload ? t('dashboard.companiesNew', { count: payload.companies.new_in_period }) : t('dashboard.companiesHint')}
          icon={<Building2 size={16} />}
          value={payload ? payload.companies.total : companies.isLoading ? <Skeleton className="h-7 w-12" /> : companies.isError ? t('common.unavailable') : <span>{companies.data?.meta.total}</span>}
        />
        <CompactKpiCard
          label={t('dashboard.activeSubscriptions')}
          hint={payload ? t('dashboard.currentSubscription') : t('dashboard.subscriptionsMissing')}
          icon={<LineChart size={16} />}
          value={payload ? payload.subscriptions.active : <UnavailableState label={t('common.unavailable')} />}
        />
        <CompactKpiCard
          label={t('dashboard.revenue')}
          hint={payload ? t('dashboard.mrrHint') : t('dashboard.revenueMissing')}
          icon={<CircleDollarSign size={16} />}
          value={payload ? (revenue ?? <p data-testid="revenue-empty">{t('dashboard.noRecurring')}</p>) : <p data-testid="revenue-unavailable"><UnavailableState label={t('common.unavailable')} /></p>}
        />
        <CompactKpiCard
          label={t('dashboard.expirations')}
          hint={payload ? t('dashboard.expirationHint') : t('dashboard.renewalsMissing')}
          icon={<CalendarClock size={16} />}
          value={expirations ? expirations.count : <UnavailableState label={t('common.unavailable')} />}
        />
      </KpiGrid>
      {companies.isError ? (
        <ErrorState
          message={companies.error instanceof ApiRequestError ? companies.error.message : t('common.error')}
          onRetry={() => void companies.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {dashboard.isError ? (
        <ErrorState
          message={dashboard.error instanceof ApiRequestError ? dashboard.error.message : t('common.error')}
          onRetry={() => void dashboard.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      <div className="mb-4 grid gap-3.5 xl:grid-cols-[1.4fr_0.8fr]">
        <DashboardChartCard title={t('dashboard.companyGrowth')} aside={health.data ? t(`status.${health.data.data.status}`) : undefined}>
          {payload?.company_growth ? <GrowthBars points={payload.company_growth.points} /> : payload && payload.growth.has_activity ? <GrowthBars points={payload.growth.points} /> : <UnavailableChart />}
        </DashboardChartCard>
        <DashboardChartCard title={payload ? t('dashboard.lifecycleCurrent') : t('dashboard.lifecycle')} aside={payload ? t('dashboard.currentSubscription') : t('common.unavailable')}>
          {payload ? <LifecycleDonut subscriptions={payload.subscriptions} /> : <p className="py-8 text-sm text-[var(--muted)]">{t('dashboard.subscriptionsMissing')}</p>}
        </DashboardChartCard>
      </div>
      <div className="mb-4 grid gap-3.5 xl:grid-cols-2">
        <DashboardChartCard title={t('dashboard.revenueChart')} aside={t('dashboard.revenueChartHint')}>
          {payload?.revenue.paid_by_month ? <GrowthBars points={payload.revenue.paid_by_month.points.map((point) => ({ month: point.month, count: amountOf(point.amounts) }))} /> : <UnavailableChart />}
          {payload?.revenue.paid_by_month ? <p className="mt-2 text-xs text-[var(--muted)]">{payload.revenue.paid_by_month.points.map((point) => `${point.month} ${moneyOf(point.amounts)}`).join(' · ')}</p> : null}
        </DashboardChartCard>
        <DashboardChartCard title={t('dashboard.mrrChart')} aside={t('dashboard.mrrHint')}>
          {payload?.revenue.mrr_by_plan && payload.revenue.mrr_by_plan.length > 0 ? (
            <GrowthBars points={payload.revenue.mrr_by_plan.map((row) => ({ month: row.plan_name || t('common.unavailable'), count: amountOf(row.amounts) }))} />
          ) : <p className="py-8 text-sm text-[var(--muted)]">{t('dashboard.noRecurring')}</p>}
        </DashboardChartCard>
      </div>
      <DataTableCard title={payload ? t('dashboard.expirations') : t('dashboard.renewals')} note={payload ? t('dashboard.expirationNote') : t('dashboard.renewalsNote')}>
        <table className="data-table">
          <thead>
            <tr>
              <th>{t('companies.name')}</th>
              <th>{t('companies.planColumn')}</th>
              <th>{t('companies.renewal')}</th>
              <th>{t('companies.status')}</th>
            </tr>
          </thead>
          <tbody>
            {payload && expirations && expirations.rows.length > 0 ? expirations.rows.map((row) => (
              <tr key={row.subscription_id}>
                <td><Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/subscriptions/${row.company_id}`}>{row.company_name ?? row.company_id}</Link></td>
                <td>{row.plan_name ?? t('common.unavailable')}</td>
                <td>{formatKolkata(row.ends_at, i18n.language) ?? t('common.unavailable')}</td>
                <td>{row.kind === 'trial_expiry' ? t('dashboard.bucket.trial') : row.kind === 'complimentary_expiry' ? t('freeAccess.access.complimentary') : t('dashboard.periodExpiry')}</td>
              </tr>
            )) : (
              <tr>
                <td colSpan={4}><UnavailableState label={payload ? t('dashboard.noExpirations') : t('dashboard.renewalsMissing')} /></td>
              </tr>
            )}
          </tbody>
        </table>
      </DataTableCard>
    </div>
  )
}
