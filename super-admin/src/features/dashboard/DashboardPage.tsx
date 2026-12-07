import { keepPreviousData, useQuery } from '@tanstack/react-query'
import {
  Activity,
  Building2,
  CheckCircle2,
  ClipboardList,
  Clock3,
  CreditCard,
  FileBarChart,
  Gift,
  Hourglass,
  Infinity as InfinityIcon,
  LifeBuoy,
  Plus,
  TimerOff,
  Wallet,
} from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listCompanies } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { fetchHealth } from '@/api/health'
import { listAuditEvents, platformDashboard, type DashboardPayload, type MoneyAmount } from '@/api/platform'
import { AreaChart, ColumnChart, compactRupees, DonutChart, RankedBars, type Point, type Share } from '@/components/charts'
import { DataTable, PageHeader, rowTitle, StatCard, StatGrid, textLink, UnavailableState } from '@/components/platform'
import { Button, Card, DateField, EmptyState, ErrorState, Field, LoadingState, Skeleton, StatusBadge, type Tone } from '@/components/ui'
import { UnavailableChart } from '@/components/UnavailableChart'
import { useCanManagePlatform } from '@/features/auth/permissions'
import { formatBusinessDate, formatKolkata } from '@/lib/datetime'
import { codeLabel } from '@/i18n/codes'
import { formatMoney } from '@/lib/decimal'

const companyTone: Record<string, Tone> = { active: 'ok', trial: 'warn', suspended: 'bad', expired: 'bad' }

function moneyOf(rows: MoneyAmount[] | undefined): string {
  if (!rows || rows.length === 0) return formatMoney('0.00', 'INR')
  return rows.map((row) => formatMoney(row.amount, row.currency)).join(' · ')
}

/** Chart heights only. The labels carry the exact server strings. */
function amountOf(rows: MoneyAmount[] | undefined): number {
  const row = rows?.find((item) => item.currency === 'INR') ?? rows?.[0]
  return row ? Number(row.amount) : 0
}

/** "2026-07" as a short month name in the reader's language. */
function monthLabel(month: string, language: string): string {
  const date = new Date(`${month}-01T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? month : new Intl.DateTimeFormat(language, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(date)
}

function LifecycleChart({ subscriptions }: { subscriptions: DashboardPayload['subscriptions'] }) {
  const { t } = useTranslation()
  const all: Array<Omit<Share, 'label' | 'value'> & { value: number | undefined }> = [
    { key: 'active', value: subscriptions.active, color: 'text-success', to: '/subscriptions' },
    { key: 'complimentary', value: subscriptions.complimentary, color: 'text-accent' },
    { key: 'trial', value: subscriptions.trial, color: 'text-primary' },
    { key: 'pending_payment', value: subscriptions.pending_payment, color: 'text-warning/55' },
    { key: 'past_due', value: subscriptions.past_due, color: 'text-warning' },
    { key: 'expired', value: subscriptions.expired, color: 'text-danger' },
    { key: 'suspended', value: subscriptions.suspended, color: 'text-danger/55' },
    { key: 'cancelled', value: subscriptions.cancelled, color: 'text-muted' },
    { key: 'none', value: subscriptions.none, color: 'text-line-strong' },
  ]
  const required = new Set(['active', 'trial', 'expired', 'cancelled'])
  const parts: Share[] = all
    .map((part) => ({ ...part, value: part.value ?? 0, label: t(`dashboard.bucket.${part.key}`) }))
    .filter((part) => part.value > 0 || required.has(part.key))
  return <DonutChart testId="lifecycle-chart" parts={parts} total={parts.reduce((sum, part) => sum + part.value, 0)} totalLabel={t('dashboard.companiesCounted')} emptyText={t('dashboard.chartMissing')} />
}

export function DashboardPage() {
  const { t, i18n } = useTranslation()
  const canManage = useCanManagePlatform()
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  // Companies come newest first, so the first page is also the latest registrations.
  const companies = useQuery({
    queryKey: ['companies', 'recent'],
    queryFn: ({ signal }) => listCompanies({ page: 1, perPage: 5 }, signal),
  })
  const activity = useQuery({
    queryKey: ['platform-audit', 'recent'],
    queryFn: async ({ signal }) => (await listAuditEvents({ page: 1 }, signal)) ?? null,
  })
  const health = useQuery({ queryKey: ['health'], queryFn: ({ signal }) => fetchHealth(signal) })
  const dashboard = useQuery({
    queryKey: ['platform-dashboard', from, to],
    queryFn: async ({ signal }) => (await platformDashboard({ from: from || undefined, to: to || undefined }, signal)) ?? null,
    placeholderData: keepPreviousData,
  })
  const payload = dashboard.data?.data
  const expirations = payload?.upcoming_period_expirations
  // The server resolves the range it actually used, including defaults when no dates are chosen.
  const periodFrom = formatBusinessDate(payload?.period?.from, i18n.language)
  const periodTo = formatBusinessDate(payload?.period?.to, i18n.language)
  const period = periodFrom && periodTo ? { from: periodFrom, to: periodTo } : null
  // Read defensively: an older or partial response must not break the whole dashboard.
  const runtime = payload?.runtime as DashboardPayload['runtime'] | undefined
  const recent = companies.data?.data.companies ?? []
  const events = (activity.data?.data.audit_events ?? []).slice(0, 6)

  const unavailable = <UnavailableState label={t('common.unavailable')} />
  /** A figure the API did not send is shown as unavailable, never as zero. */
  const figure = (value: number | undefined) => (typeof value === 'number' ? value : dashboard.isLoading ? <Skeleton className="h-7 w-12" /> : unavailable)
  const subscriptions = payload?.subscriptions
  const lifetime = subscriptions?.lifetime
  const temporary = typeof subscriptions?.complimentary === 'number' && typeof lifetime === 'number' ? subscriptions.complimentary - lifetime : undefined
  const totalCompanies = payload ? payload.companies.total : companies.isLoading ? <Skeleton className="h-7 w-12" /> : companies.isError ? unavailable : companies.data?.meta.total

  const createActions = [
    { to: '/companies/new', label: t('companies.create'), icon: Plus, tone: 'primary' as const },
    { to: '/subscriptions/new', label: t('saas.create'), icon: CreditCard, tone: 'secondary' as const },
    { to: '/plans/new', label: t('plans.create'), icon: ClipboardList, tone: 'secondary' as const },
  ]
  const shortcuts = [
    { to: '/billing', label: t('nav.billing'), icon: Wallet },
    { to: '/support', label: t('nav.supportAccess'), icon: LifeBuoy },
    { to: '/reports', label: t('nav.reports'), icon: FileBarChart },
  ]
  const months = (points: Array<{ month: string; count: number }>): Point[] => points.map((point) => ({ key: point.month, label: monthLabel(point.month, i18n.language), value: point.count }))
  const growthPoints = payload?.company_growth ? months(payload.company_growth.points) : payload?.growth?.has_activity ? months(payload.growth.points) : null

  return (
    <div>
      <PageHeader
        title={t('dashboard.title')}
        description={t('dashboard.lead')}
        actions={canManage ? (
          <div className="flex flex-wrap gap-2" aria-label={t('dashboard.quickActions')} role="group">
            {createActions.map(({ to: target, label, icon: Icon, tone }) => (
              <Button key={target} asChild tone={tone}><Link to={target}><Icon aria-hidden="true" className="size-4" />{label}</Link></Button>
            ))}
          </div>
        ) : undefined}
      />

      <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-wrap items-end gap-2">
          <Field label={t('dashboard.rangeFrom')} className="w-36"><DateField value={from} max={to || undefined} onChange={(event) => setFrom(event.target.value)} /></Field>
          <Field label={t('dashboard.rangeTo')} className="w-36"><DateField value={to} min={from || undefined} onChange={(event) => setTo(event.target.value)} /></Field>
        </div>
        <nav className="hidden flex-wrap gap-1 sm:flex" aria-label={t('dashboard.shortcuts')}>
          {shortcuts.map(({ to: target, label, icon: Icon }) => (
            <Button key={target} asChild tone="ghost" size="sm"><Link to={target}><Icon aria-hidden="true" className="size-3.5" />{label}</Link></Button>
          ))}
        </nav>
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
        {health.data ? <StatusBadge tone={health.data.data.status === 'ok' ? 'ok' : 'warn'}>{t('dashboard.api')}: {t(`status.${health.data.data.status}`)}</StatusBadge> : null}
        {payload ? <p data-testid="dashboard-period">{period
          ? t('dashboard.periodApplied', { from: period.from, to: period.to, timezone: payload.period?.timezone ?? 'Asia/Kolkata' })
          : t('dashboard.periodUnknown')}</p> : null}
        {/* Before the dashboard loads the gateway is stated as off; once loaded the server's setting decides. */}
        <p data-testid="gateway-state">{runtime?.live_gateway_enabled ? t('dashboard.gatewayOn') : t('dashboard.gatewayOff')}</p>
        {runtime ? <p data-testid="renewal-charges">{runtime.automatic_renewal_charges_enabled ? t('dashboard.renewalChargesOn') : t('dashboard.renewalChargesOff')}</p> : null}
      </div>

      {companies.isError || dashboard.isError ? (
        <div className="mb-4 space-y-2">
          {companies.isError ? <ErrorState message={companies.error instanceof ApiRequestError ? companies.error.message : t('common.error')} onRetry={() => void companies.refetch()} retryLabel={t('common.retry')} /> : null}
          {dashboard.isError ? <ErrorState message={dashboard.error instanceof ApiRequestError ? dashboard.error.message : t('common.error')} onRetry={() => void dashboard.refetch()} retryLabel={t('common.retry')} /> : null}
        </div>
      ) : null}

      <div className="mb-3 grid grid-cols-2 gap-3 md:grid-cols-3">
        <StatCard emphasis tone="info" label={t('dashboard.companies')} icon={Building2} to="/companies" value={totalCompanies} hint={payload && typeof payload.companies.new_in_period === 'number' ? t('dashboard.companiesNew', { count: payload.companies.new_in_period }) : t('dashboard.companiesHint')} />
        <StatCard emphasis tone="ok" label={t('dashboard.paidSubscriptions')} icon={CreditCard} to="/subscriptions" value={figure(subscriptions?.active)} hint={t('dashboard.paidHint')} />
        <div className="col-span-2 md:col-span-1"><StatCard
          emphasis
          tone="info"
          label={t('dashboard.revenue')}
          icon={Wallet}
          value={payload
            ? payload.revenue.contracted_mrr.length > 0
              ? moneyOf(payload.revenue.contracted_mrr)
              : <p className="text-sm font-medium text-muted" data-testid="revenue-empty">{t('dashboard.noRecurring')}</p>
            : <p data-testid="revenue-unavailable">{unavailable}</p>}
          hint={payload ? t('dashboard.mrrShort') : t('dashboard.revenueMissing')}
        /></div>
      </div>
      <StatGrid columns={6} className="mb-3">
        <StatCard tone="ok" label={t('dashboard.activeCompanies')} icon={CheckCircle2} value={figure(payload?.companies.active)} hint={t('dashboard.companyStatusHint')} />
        <StatCard tone="info" label={t('dashboard.trialCompanies')} icon={Clock3} value={figure(payload?.companies.trial)} hint={t('dashboard.companyStatusHint')} />
        <StatCard tone="info" label={t('dashboard.lifetimeFree')} icon={InfinityIcon} value={figure(lifetime)} hint={t('dashboard.freeHint')} testId="stat-lifetime" />
        <StatCard tone="info" label={t('dashboard.temporaryFree')} icon={Gift} value={figure(temporary)} hint={t('dashboard.freeHint')} testId="stat-complimentary" />
        <StatCard tone="bad" label={t('dashboard.expiredSubscriptions')} icon={TimerOff} value={figure(subscriptions?.expired)} hint={t('dashboard.currentSubscription')} />
        <StatCard tone="warn" label={t('dashboard.expiringSoon')} icon={Hourglass} value={figure(expirations?.count)} hint={t('dashboard.expiringHint')} />
      </StatGrid>

      <div className="mb-3 grid gap-3 xl:grid-cols-[1.4fr_1fr]">
        <Card title={t('dashboard.companyGrowth')} note={t('dashboard.growthHint')}>
          {growthPoints ? <AreaChart testId="growth-chart" label={t('dashboard.companyGrowth')} points={growthPoints} /> : <UnavailableChart />}
        </Card>
        <Card title={payload ? t('dashboard.lifecycleCurrent') : t('dashboard.lifecycle')} note={payload ? t('dashboard.currentSubscription') : undefined}>
          {subscriptions ? <LifecycleChart subscriptions={subscriptions} /> : <p className="py-6 text-sm text-muted">{t('dashboard.subscriptionsMissing')}</p>}
        </Card>
      </div>

      <div className="mb-3 grid gap-3 xl:grid-cols-[1.4fr_1fr]">
        <Card title={t('dashboard.revenueChart')} note={t('dashboard.revenueChartHint')}>
          {payload?.revenue.paid_by_month
            ? <ColumnChart label={t('dashboard.revenueChart')} tick={compactRupees} points={payload.revenue.paid_by_month.points.map((point) => ({ key: point.month, label: monthLabel(point.month, i18n.language), value: amountOf(point.amounts), text: moneyOf(point.amounts) }))} />
            : <UnavailableChart />}
        </Card>
        <Card title={t('dashboard.mrrChart')} note={t('dashboard.mrrHint')}>
          {payload?.revenue.mrr_by_plan && payload.revenue.mrr_by_plan.length > 0 ? (
            <RankedBars points={payload.revenue.mrr_by_plan.map((row, index) => ({ key: `${row.plan_name}-${index}`, label: row.plan_name || t('common.unavailable'), value: amountOf(row.amounts), text: moneyOf(row.amounts) }))} />
          ) : <p className="py-6 text-sm text-muted">{t('dashboard.noRecurring')}</p>}
        </Card>
      </div>

      <div className="mb-3 grid gap-3 xl:grid-cols-2">
        <DataTable title={t('dashboard.recentCompanies')} action={<Link className={`${textLink} text-xs`} to="/companies">{t('dashboard.viewAll')}</Link>} loading={companies.isLoading}>
          {recent.length > 0 ? (
            <table className="data-table">
              <thead><tr><th>{t('companies.name')}</th><th>{t('companies.columnId')}</th><th>{t('lists.companyStatus')}</th></tr></thead>
              <tbody>
                {recent.map((company) => (
                  <tr key={company.id}>
                    <td><Link className={rowTitle} to={`/companies/${company.id}`}>{company.name}</Link></td>
                    <td className="card-hide text-muted">{company.code}</td>
                    <td><StatusBadge tone={companyTone[company.status] ?? 'neutral'}>{t(`status.${company.status}`)}</StatusBadge></td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : companies.isSuccess ? <EmptyState compact title={t('companies.empty')} /> : null}
        </DataTable>
        <Card title={t('dashboard.recentActivity')} action={<Link className={`${textLink} text-xs`} to="/audit">{t('dashboard.viewAll')}</Link>}>
          {activity.isLoading ? <LoadingState className="p-0" label={t('common.loading')} /> : null}
          {events.length > 0 ? (
            <ul className="divide-y divide-line text-sm">
              {events.map((event) => (
                <li key={event.id} className="flex items-center gap-2.5 py-1.5">
                  <Activity aria-hidden="true" className="size-3.5 shrink-0 text-muted" />
                  <Link className={`${rowTitle} min-w-0 flex-1 truncate`} to={`/audit/${event.id}`}>{codeLabel(event.action, i18n.language)}</Link>
                  <span className="shrink-0 text-xs text-muted">{formatKolkata(event.created_at, i18n.language) ?? t('common.unavailable')}</span>
                </li>
              ))}
            </ul>
          ) : activity.isLoading ? null : <p className="py-6 text-sm text-muted">{activity.data?.data.audit_events ? t('dashboard.noActivity') : t('dashboard.activityMissing')}</p>}
        </Card>
      </div>

      <DataTable title={payload ? t('dashboard.expirations') : t('dashboard.renewals')} note={payload ? t('dashboard.expirationNote') : t('dashboard.renewalsNote')}>
        {payload && expirations && expirations.rows.length > 0 ? (
          <table className="data-table">
            <thead>
              <tr><th>{t('companies.name')}</th><th>{t('companies.planColumn')}</th><th>{t('companies.expiry')}</th><th>{t('lists.access')}</th></tr>
            </thead>
            <tbody>
              {expirations.rows.map((row) => (
                <tr key={row.subscription_id}>
                  <td><Link className={rowTitle} to={`/subscriptions/${row.company_id}`}>{row.company_name ?? row.company_id}</Link></td>
                  <td>{row.plan_name ?? t('common.unavailable')}</td>
                  <td className="nowrap">{formatKolkata(row.ends_at, i18n.language) ?? t('common.unavailable')}</td>
                  <td>{row.kind === 'trial_expiry' ? t('dashboard.bucket.trial') : row.kind === 'complimentary_expiry' ? t('freeAccess.access.complimentary') : t('dashboard.periodExpiry')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : <div className="border-t border-line"><EmptyState compact title={payload ? t('dashboard.noExpirations') : t('dashboard.renewalsMissing')} /></div>}
      </DataTable>
    </div>
  )
}
