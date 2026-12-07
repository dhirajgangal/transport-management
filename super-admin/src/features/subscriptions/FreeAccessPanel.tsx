import * as Dialog from '@radix-ui/react-dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import {
  convertFreeToPaid,
  extendFreeAccess,
  grantFreeAccess,
  revokeFreeAccess,
  showComplimentary,
  updateFreeAccess,
  type ComplimentaryOverview,
  type ComplimentaryRecord,
} from '@/api/complimentary'
import { ApiRequestError } from '@/api/errors'
import { listPlans } from '@/api/saas'
import type { SaasPlan } from '@/api/types'
import { Badge, Button, Card, ErrorState, FieldError, Skeleton, TextField } from '@/components/ui'
import { useCanManagePlatform } from '@/features/auth/permissions'
import { PlanPicker } from '@/features/companies/PlanPicker'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import {
  DURATIONS,
  LIMIT_FIELDS,
  durationBody,
  limitText,
  parseLimits,
  type Duration,
  type LimitText,
} from '@/features/subscriptions/freeAccessForm'
import { formatKolkata } from '@/lib/datetime'

type Mode = 'grant' | 'extend' | 'manage' | 'convert' | 'revoke'
const MODES: Mode[] = ['grant', 'extend', 'manage', 'convert', 'revoke']

/** Which actions the server would accept for the company's current subscription. */
function allowed(mode: Mode, current: ComplimentaryRecord | null): boolean {
  const live = current?.status === 'active' || current?.status === 'suspended'
  if (mode === 'grant') return !live
  if (current === null) return false
  if (mode === 'extend') return !current.lifetime && (current.status === 'active' || current.status === 'expired')
  if (mode === 'convert') return live || current.status === 'expired'
  return live
}

export function FreeAccessPanel({ companyId }: { companyId: number }) {
  const { t, i18n } = useTranslation()
  const canManage = useCanManagePlatform()
  const [mode, setMode] = useState<Mode | null>(null)
  const overview = useQuery({
    queryKey: ['platform-complimentary', companyId],
    queryFn: async ({ signal }) => (await showComplimentary(companyId, signal)) ?? null,
  })
  const data = overview.data?.data
  const history = data?.history ?? []
  const current = data?.current_is_complimentary ? history[0] ?? null : null
  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('common.unavailable')

  return (
    <Card title={t('freeAccess.title')} action={data ? <AccessBadge type={data.access_type} /> : undefined}>
      {overview.isLoading ? <Skeleton className="h-24" /> : null}
      {overview.isError ? (
        <ErrorState
          message={overview.error instanceof ApiRequestError ? overview.error.message : t('common.error')}
          onRetry={() => void overview.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {data ? (
        <>
          <p className="text-sm text-[var(--muted)]">
            {current && (current.status === 'active' || current.status === 'suspended')
              ? current.lifetime ? t('freeAccess.summaryLifetime') : t('freeAccess.summaryUntil', { date: when(current.ends_at) })
              : t('freeAccess.summaryNone')}
          </p>
          <div className="mt-3 flex flex-wrap gap-2">
            {MODES.map((item) => (
              <Button
                key={item}
                type="button"
                tone={item === 'revoke' ? 'danger' : item === 'grant' ? 'primary' : 'ghost'}
                className={item === 'grant' || item === 'revoke' ? undefined : 'border border-[var(--line)]'}
                data-testid={`free-access-${item}`}
                disabled={!canManage || !allowed(item, current)}
                onClick={() => setMode(item)}
              >
                {t(`freeAccess.action.${item}`)}
              </Button>
            ))}
          </div>
          <h3 className="mt-5 text-sm font-semibold">{t('freeAccess.history')}</h3>
          {history.length === 0 ? <p className="mt-1 text-sm text-[var(--muted)]">{t('freeAccess.noHistory')}</p> : (
            <div className="table-scroll">
              <table className="data-table" data-testid="free-access-history">
                <thead>
                  <tr>
                    <th>{t('saas.columnTime')}</th>
                    <th>{t('saas.columnAction')}</th>
                    <th>{t('freeAccess.reason')}</th>
                    <th>{t('saas.columnActor')}</th>
                    <th>{t('freeAccess.ends')}</th>
                  </tr>
                </thead>
                <tbody>
                  {history.flatMap((record) => record.events.map((event) => (
                    <tr key={event.id}>
                      <td>{when(event.occurred_at)}</td>
                      <td>{t(`freeAccess.event.${event.event_type.replace('.', '_')}`, { defaultValue: event.event_type })}</td>
                      <td>{event.reason ?? '—'}</td>
                      <td>{event.actor_name ?? t('freeAccess.system')}</td>
                      <td>{record.lifetime ? t('freeAccess.never') : when(record.ends_at)}</td>
                    </tr>
                  )))}
                </tbody>
              </table>
            </div>
          )}
          {mode ? <FreeAccessDialog key={mode} mode={mode} companyId={companyId} overview={data} current={current} onClose={() => setMode(null)} /> : null}
        </>
      ) : null}
    </Card>
  )
}

function FreeAccessDialog({ mode, companyId, overview, current, onClose }: {
  mode: Mode
  companyId: number
  overview: ComplimentaryOverview
  current: ComplimentaryRecord | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  // A synchronous guard: React state cannot stop a second click before the next render.
  const busy = useRef(false)
  const plans = useQuery({
    queryKey: ['saas-plans'],
    queryFn: ({ signal }) => listPlans(signal),
    enabled: mode === 'grant' || mode === 'convert',
  })
  const everything = overview.approved_features.filter((feature) => feature.in_all).map((feature) => feature.code)
  const [planId, setPlanId] = useState('')
  const [duration, setDuration] = useState<Duration>('lifetime')
  const [date, setDate] = useState('')
  const [codes, setCodes] = useState<string[]>(mode === 'manage' ? current?.feature_codes ?? [] : everything)
  const [limits, setLimits] = useState<LimitText>(limitText(mode === 'manage' ? current?.limits : null))
  const [cycle, setCycle] = useState<'monthly' | 'yearly'>('monthly')
  const [reference, setReference] = useState('')
  const [reason, setReason] = useState('')
  const [notice, setNotice] = useState<string | null>(null)

  const editsFeatures = mode === 'grant' || mode === 'manage'
  const editsDuration = mode === 'grant' || mode === 'extend'
  const parsedLimits = parseLimits(limits)
  const ends = durationBody(duration, date)
  const valid = reason.trim().length >= 3
    && (!editsDuration || ends !== null)
    && (!editsFeatures || (parsedLimits !== null && codes.length > 0))
    && (mode !== 'convert' || planId !== '')

  // Choosing a plan copies its features and limits; they can still be changed before granting.
  const choosePlan = (id: string, rows: SaasPlan[]) => {
    setPlanId(id)
    if (mode !== 'grant') return
    const version = rows.find((plan) => String(plan.id) === id)?.current_version
    setCodes(version ? version.feature_codes ?? [] : everything)
    setLimits(limitText(version ? {
      vehicles: version.limit_vehicles,
      drivers: version.limit_drivers,
      users: version.limit_users,
      storage_bytes: version.limit_storage_bytes,
    } : null))
  }

  const mutation = useMutation({
    mutationFn: async () => {
      const why = reason.trim()
      if (mode === 'revoke') return revokeFreeAccess(companyId, why)
      if (mode === 'convert') {
        return convertFreeToPaid(companyId, {
          plan_id: Number(planId),
          billing_interval: cycle,
          payment_reference: reference.trim() === '' ? null : reference.trim(),
          reason: why,
        })
      }
      if (mode === 'extend') return extendFreeAccess(companyId, { ...ends, reason: why })
      const entitlements = { feature_codes: codes, limits: parsedLimits ?? undefined, reason: why }
      if (mode === 'manage') return updateFreeAccess(companyId, entitlements)
      return grantFreeAccess(companyId, { ...entitlements, ...ends, plan_id: planId === '' ? null : Number(planId) })
    },
    onSuccess: async () => {
      await Promise.all([
        'platform-complimentary', 'platform-subscription', 'platform-usage', 'platform-events', 'platform-billing',
        'company-subscription', 'company-summaries', 'companies', 'platform-subscriptions', 'platform-audit',
      ].map((key) => queryClient.invalidateQueries({ queryKey: [key] })))
      onClose()
    },
    // The dialog stays open on failure so the operator can read the reason and retry or cancel.
    onError: (error) => setNotice(error instanceof ApiRequestError ? error.message : t('common.error')),
  })
  const pending = mutation.isPending
  const submit = () => {
    if (busy.current || !valid) return
    busy.current = true
    setNotice(null)
    mutation.mutate(undefined, { onSettled: () => { busy.current = false } })
  }
  const select = 'mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px] font-normal'
  const closesSubscription = mode === 'grant' && ['paid', 'trial', 'pending_payment', 'past_due', 'suspended'].includes(overview.access_type)

  return (
    <Dialog.Root open onOpenChange={(open) => { if (!open && !pending) onClose() }}>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
        <Dialog.Content data-testid="free-access-dialog" className="fixed left-1/2 top-1/2 z-50 max-h-[calc(100dvh-2rem)] w-[min(calc(100%-2rem),36rem)] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 text-[var(--ink)]">
          <Dialog.Title className="text-lg font-semibold">{t(`freeAccess.action.${mode}`)} · {overview.company.name}</Dialog.Title>
          <Dialog.Description className="mt-2 text-sm text-[var(--muted)]">{t(`freeAccess.help.${mode}`)}</Dialog.Description>
          {closesSubscription ? <p className="mt-2 text-sm font-semibold" data-testid="free-access-replaces">{t('freeAccess.replaces')}</p> : null}
          {(mode === 'grant' || mode === 'convert') && overview.unpaid_invoices > 0 ? <p className="mt-2 text-sm text-[var(--muted)]">{t('freeAccess.unpaid', { total: overview.unpaid_invoices })}</p> : null}
          {overview.company.status === 'suspended' || overview.company.status === 'expired' ? <p className="mt-2 text-sm text-[var(--danger)]">{t('freeAccess.companyBlocked')}</p> : null}

          {mode === 'grant' || mode === 'convert' ? (
            <div className="mt-3 text-[12px] font-semibold">
              {mode === 'grant' ? t('freeAccess.planOptional') : t('saas.columnPlan')}
              <div className="mt-1 font-normal">
                <PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={(id) => choosePlan(id, plans.data?.data.plans ?? [])} disabled={pending} />
              </div>
            </div>
          ) : null}

          {editsDuration ? (
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
              <label className="block text-[12px] font-semibold">
                {t('freeAccess.duration')}
                <select className={select} data-testid="free-access-duration" value={duration} onChange={(event) => setDuration(event.target.value as Duration)}>
                  {DURATIONS.map((value) => <option key={value} value={value}>{t(`freeAccess.durations.d${value}`)}</option>)}
                </select>
              </label>
              {duration === 'date' ? (
                <label className="block text-[12px] font-semibold">
                  {t('freeAccess.lastDay')}
                  <TextField className="mt-1 font-normal" type="date" data-testid="free-access-date" max="2037-12-31" value={date} onChange={(event) => setDate(event.target.value)} />
                </label>
              ) : null}
            </div>
          ) : null}

          {editsFeatures ? (
            <>
              <fieldset className="mt-4">
                <legend className="text-[12px] font-semibold">{t('freeAccess.features', { total: codes.length })}</legend>
                <div className="mt-1 flex gap-3 text-xs font-semibold text-primary">
                  <button type="button" data-testid="free-access-all" onClick={() => setCodes([...new Set([...codes, ...everything])])}>{t('freeAccess.allFeatures')}</button>
                  <button type="button" onClick={() => setCodes([])}>{t('freeAccess.noFeatures')}</button>
                </div>
                <div className="mt-2 grid max-h-44 gap-1 overflow-y-auto rounded-[8px] border border-[var(--line)] p-3 sm:grid-cols-2">
                  {overview.approved_features.map((feature) => (
                    <label key={feature.code} className="flex items-start gap-2 text-[13px]">
                      <input
                        type="checkbox"
                        className="mt-0.5"
                        data-testid={`feature-${feature.code}`}
                        checked={codes.includes(feature.code)}
                        onChange={(event) => setCodes(event.target.checked ? [...codes, feature.code] : codes.filter((code) => code !== feature.code))}
                      />
                      <span>
                        {feature.name}
                        {feature.in_all ? null : <span className="ml-2"><Badge tone="warn">{t('saas.featureState.testOff')}</Badge></span>}
                      </span>
                    </label>
                  ))}
                </div>
              </fieldset>
              <p className="mt-1 text-[11px] text-[var(--muted)]">{t('freeAccess.featuresEnforced')}</p>
              <fieldset className="mt-4">
                <legend className="text-[12px] font-semibold">{t('freeAccess.limits')}</legend>
                <div className="mt-1 grid gap-2 sm:grid-cols-2">
                  {LIMIT_FIELDS.map((field) => (
                    <label key={field} className="block text-[12px] text-[var(--muted)]">
                      {t(`freeAccess.limit.${field}`)}
                      <TextField
                        className="mt-1"
                        inputMode="numeric"
                        data-testid={`limit-${field}`}
                        placeholder={t('saas.unlimited')}
                        value={limits[field]}
                        onChange={(event) => setLimits({ ...limits, [field]: event.target.value })}
                      />
                    </label>
                  ))}
                </div>
                <FieldError>{parsedLimits === null ? t('freeAccess.limitsInvalid') : undefined}</FieldError>
              </fieldset>
            </>
          ) : null}

          {mode === 'convert' ? (
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
              <label className="block text-[12px] font-semibold">
                {t('saas.billingCycle')}
                <select className={select} value={cycle} onChange={(event) => setCycle(event.target.value as 'monthly' | 'yearly')}>
                  <option value="monthly">{t('companies.monthly')}</option>
                  <option value="yearly">{t('companies.yearly')}</option>
                </select>
              </label>
              <label className="block text-[12px] font-semibold">
                {t('freeAccess.paymentReference')}
                <TextField className="mt-1 font-normal" data-testid="free-access-reference" maxLength={120} value={reference} onChange={(event) => setReference(event.target.value)} />
              </label>
            </div>
          ) : null}

          <label className="mt-4 block text-[12px] font-semibold">
            {t('freeAccess.reason')}
            <TextField className="mt-1 font-normal" data-testid="free-access-reason" maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />
            <span className="mt-1 block text-[11px] font-normal text-[var(--muted)]">{t('freeAccess.reasonHint')}</span>
          </label>
          {notice ? <p role="alert" className="mt-3 text-sm text-[var(--danger)]">{notice}</p> : null}
          <div className="mt-4 flex justify-end gap-2">
            <Dialog.Close asChild>
              <Button type="button" tone="ghost" disabled={pending}>{t('common.cancel')}</Button>
            </Dialog.Close>
            <Button type="button" tone={mode === 'revoke' ? 'danger' : undefined} data-testid="free-access-confirm" disabled={pending || !valid} onClick={submit}>
              {t(`freeAccess.action.${mode}`)}
            </Button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  )
}
