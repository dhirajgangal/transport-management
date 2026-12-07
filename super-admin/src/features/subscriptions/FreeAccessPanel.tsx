import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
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
import { Modal } from '@/components/overlays'
import { toast } from '@/components/toast'
import { Alert, Badge, Button, Card, Checkbox, DateField, ErrorState, Field, FieldError, LoadingState, Select, TextField } from '@/components/ui'
import { useCanManagePlatform } from '@/features/auth/permissions'
import { PlanPicker } from '@/features/companies/PlanPicker'
import { AccessBadge } from '@/features/subscriptions/AccessBadge'
import { featureName } from '@/features/plans/featureName'
import {
  DURATIONS,
  LIMIT_FIELDS,
  durationBody,
  limitText,
  parseLimits,
  type Duration,
  type LimitText,
} from '@/features/subscriptions/freeAccessForm'
import { businessDay, formatBusinessDate, formatKolkata } from '@/lib/datetime'
import { codeLabel } from '@/i18n/codes'
import { useCrumbName } from '@/components/shell/crumbName'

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

/** Older events stay one click away so the panel does not push the rest of the page down. */
const HISTORY_PREVIEW = 3

export function FreeAccessPanel({ companyId }: { companyId: number }) {
  const { t, i18n } = useTranslation()
  const canManage = useCanManagePlatform()
  const [mode, setMode] = useState<Mode | null>(null)
  const [showAll, setShowAll] = useState(false)
  const overview = useQuery({
    queryKey: ['platform-complimentary', companyId],
    queryFn: async ({ signal }) => (await showComplimentary(companyId, signal)) ?? null,
  })
  const data = overview.data?.data
  useCrumbName(data?.company?.name)
  const history = data?.history ?? []
  const events = history.flatMap((record) => record.events.map((event) => ({ record, event })))
  const current = data?.current_is_complimentary ? history[0] ?? null : null
  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('common.unavailable')

  return (
    <Card title={t('freeAccess.title')} action={data ? <span className="flex items-center gap-2 text-2xs text-muted">{t('lists.access')}<AccessBadge type={data.access_type} /></span> : undefined}>
      {overview.isLoading ? <LoadingState rows={2} label={t('common.loading')} className="p-0" /> : null}
      {overview.isError ? (
        <ErrorState
          message={overview.error instanceof ApiRequestError ? overview.error.message : t('common.error')}
          onRetry={() => void overview.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {data ? (
        <>
          <div>
            <p className="text-sm text-muted">
              {current && (current.status === 'active' || current.status === 'suspended')
                ? current.lifetime ? t('freeAccess.summaryLifetime') : t('freeAccess.summaryUntil', { date: when(current.ends_at) })
                : t('freeAccess.summaryNone')}
            </p>
          </div>
          {canManage ? (
            <ul className="mt-3 grid gap-2 md:grid-cols-3">
              {MODES.filter((item) => allowed(item, current)).map((item) => (
                <li key={item} className="flex flex-col items-start gap-1.5 rounded-control border border-line bg-subtle p-3">
                  <Button
                    type="button"
                    size="sm"
                    tone={item === 'revoke' ? 'dangerOutline' : item === 'grant' || item === 'convert' ? 'primary' : 'secondary'}
                    data-testid={`free-access-${item}`}
                    onClick={() => setMode(item)}
                  >
                    {t(`freeAccess.action.${item}`)}
                  </Button>
                  <p className="text-2xs text-muted">{t(`freeAccess.help.${item}`)}</p>
                </li>
              ))}
            </ul>
          ) : null}
          {events.length > 0 ? (
            <div className="mt-3 overflow-hidden rounded-control border border-line">
              <div className="table-scroll">
                <table className="data-table" data-testid="free-access-history" aria-label={t('freeAccess.history')}>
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
                    {(showAll ? events : events.slice(0, HISTORY_PREVIEW)).map(({ record, event }) => (
                      <tr key={event.id}>
                        <td className="nowrap">{when(event.occurred_at)}</td>
                        <td className="nowrap font-medium">{t(`freeAccess.event.${event.event_type.replace('.', '_')}`, { defaultValue: codeLabel(event.event_type, i18n.language) })}</td>
                        <td>{event.reason ?? '—'}</td>
                        <td className="nowrap">{event.actor_name ?? t('freeAccess.system')}</td>
                        <td className="nowrap">{record.lifetime ? t('freeAccess.never') : when(record.ends_at)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {events.length > HISTORY_PREVIEW ? (
                <button type="button" aria-expanded={showAll} className="w-full border-t border-line bg-subtle py-1.5 text-xs font-semibold text-link hover:bg-hover" onClick={() => setShowAll(!showAll)}>
                  {showAll ? t('freeAccess.showLatest') : t('freeAccess.showAll', { total: events.length })}
                </button>
              ) : null}
            </div>
          ) : <p className="mt-2 text-xs text-muted">{t('freeAccess.noHistory')}</p>}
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
  const { t, i18n } = useTranslation()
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
  const [refusedDate, setRefusedDate] = useState('')
  const noticeRef = useRef<HTMLDivElement>(null)
  // The body of a long dialog scrolls, so bring a refusal into view next to the buttons.
  useEffect(() => { if (notice) noticeRef.current?.scrollIntoView?.({ block: 'nearest' }) }, [notice])

  const editsFeatures = mode === 'grant' || mode === 'manage'
  const editsDuration = mode === 'grant' || mode === 'extend'
  const parsedLimits = parseLimits(limits)
  const ends = durationBody(duration, date)
  // The same rules the server applies, shown beside the field before anything is sent.
  const picked = editsDuration && duration === 'date' ? date : ''
  const today = businessDay(new Date())
  const currentEnd = mode === 'extend' && current?.ends_at ? businessDay(new Date(current.ends_at)) : ''
  const dateError = picked === '' ? undefined
    : picked < today ? t('freeAccess.pastDate')
      : picked < currentEnd ? t('freeAccess.beforeCurrentEnd')
        : picked === refusedDate ? t('freeAccess.dateRefused')
          : undefined
  const valid = reason.trim().length >= 3
    && (!editsDuration || (ends !== null && dateError === undefined))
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
      toast(t('freeAccess.done'))
      await Promise.all([
        'platform-complimentary', 'platform-subscription', 'platform-usage', 'platform-events', 'platform-billing',
        'company-subscription', 'company-summaries', 'companies', 'platform-subscriptions', 'platform-audit',
      ].map((key) => queryClient.invalidateQueries({ queryKey: [key] })))
      onClose()
    },
    // The dialog stays open on failure so the operator can read the reason and retry or cancel.
    onError: (error) => {
      if (error instanceof ApiRequestError && error.fieldErrors.expires_on) setRefusedDate(date)
      setNotice(error instanceof ApiRequestError ? error.message : t('common.error'))
    },
  })
  const pending = mutation.isPending
  const submit = () => {
    if (busy.current || !valid) return
    busy.current = true
    setNotice(null)
    mutation.mutate(undefined, { onSettled: () => { busy.current = false } })
  }
  const closesSubscription = mode === 'grant' && ['paid', 'trial', 'pending_payment', 'past_due', 'suspended'].includes(overview.access_type)
  const unpaid = (mode === 'grant' || mode === 'convert') && overview.unpaid_invoices > 0
  const blocked = overview.company.status === 'suspended' || overview.company.status === 'expired'
  const section = 'space-y-3 border-t border-line pt-4 first:border-t-0 first:pt-0'
  const heading = 'text-sm font-semibold'

  return (
    <Modal
      testId="free-access-dialog"
      size="md"
      title={`${t(`freeAccess.action.${mode}`)} · ${overview.company.name}`}
      description={t(`freeAccess.help.${mode}`)}
      locked={pending}
      onClose={onClose}
      footer={(
        <>
          {editsDuration && ends !== null && dateError === undefined ? (
            <p className="basis-full text-xs text-muted sm:flex-1 sm:basis-0" data-testid="free-access-summary">
              <span className="font-semibold text-ink">{duration === 'date' ? t('freeAccess.summaryUntil', { date: formatBusinessDate(date, i18n.language) ?? date }) : t(`freeAccess.durations.d${duration}`)}</span>
              {' · '}{t('freeAccess.notBillable')}
            </p>
          ) : null}
          <Button type="button" tone="secondary" disabled={pending} onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="button" tone={mode === 'revoke' ? 'danger' : 'primary'} data-testid="free-access-confirm" loading={pending} disabled={!valid} onClick={submit}>
            {t(`freeAccess.action.${mode}`)}
          </Button>
        </>
      )}
    >
      <div className="space-y-4">
        {closesSubscription || unpaid || blocked ? (
          <div className="space-y-2">
            {closesSubscription ? <Alert tone="warn" testId="free-access-replaces">{t('freeAccess.replaces')}</Alert> : null}
            {unpaid ? <Alert tone="info">{t('freeAccess.unpaid', { total: overview.unpaid_invoices })}</Alert> : null}
            {blocked ? <Alert tone="bad" role="note">{t('freeAccess.companyBlocked')}</Alert> : null}
          </div>
        ) : null}

        {mode === 'grant' || mode === 'convert' ? (
          <div className={section}>
            <h3 className={heading}>{mode === 'grant' ? t('freeAccess.planOptional') : t('saas.columnPlan')}</h3>
            <PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={(id) => choosePlan(id, plans.data?.data.plans ?? [])} disabled={pending} />
          </div>
        ) : null}

        {editsDuration ? (
          <div className={section}>
            <div className="grid items-start gap-3 sm:grid-cols-2">
              <Field label={t('freeAccess.duration')} required>
                <Select data-testid="free-access-duration" value={duration} onChange={(event) => setDuration(event.target.value as Duration)}>
                  {DURATIONS.map((value) => <option key={value} value={value}>{t(`freeAccess.durations.d${value}`)}</option>)}
                </Select>
              </Field>
              {duration === 'date' ? (
                <Field label={t('freeAccess.lastDay')} required error={dateError}>
                  <DateField data-testid="free-access-date" aria-invalid={dateError !== undefined} min={today} max="2037-12-31" value={date} onChange={(event) => setDate(event.target.value)} />
                </Field>
              ) : null}
            </div>
          </div>
        ) : null}

        {editsFeatures ? (
          <>
            <fieldset className={section}>
              <legend className={`${heading} float-left`}>{t('freeAccess.features', { total: codes.length })}</legend>
              <div className="!mt-0 flex justify-end gap-1">
                <Button type="button" tone="ghost" size="sm" data-testid="free-access-all" onClick={() => setCodes([...new Set([...codes, ...everything])])}>{t('freeAccess.allFeatures')}</Button>
                <Button type="button" tone="ghost" size="sm" onClick={() => setCodes([])}>{t('freeAccess.noFeatures')}</Button>
              </div>
              <div className="grid max-h-44 clear-both gap-x-3 gap-y-1.5 overflow-y-auto rounded-control border border-line p-3 sm:grid-cols-2">
                {overview.approved_features.map((feature) => (
                  <Checkbox
                    key={feature.code}
                    data-testid={`feature-${feature.code}`}
                    checked={codes.includes(feature.code)}
                    onChange={(event) => setCodes(event.target.checked ? [...codes, feature.code] : codes.filter((code) => code !== feature.code))}
                    label={(
                      <>
                        {featureName(t, feature)}
                        {feature.in_all ? null : <span className="ml-2"><Badge tone="warn">{t('saas.featureState.testOff')}</Badge></span>}
                      </>
                    )}
                  />
                ))}
              </div>
              <p className="text-xs text-muted">{t('freeAccess.featuresEnforced')}</p>
            </fieldset>
            <fieldset className="border-t border-line pt-4">
              <legend className="sr-only">{t('freeAccess.limits')}</legend>
              <p aria-hidden="true" className={`${heading} mb-2`}>{t('freeAccess.limits')}</p>
              <div className="grid gap-3 sm:grid-cols-2">
                {LIMIT_FIELDS.map((field) => (
                  <Field key={field} label={t(`freeAccess.limit.${field}`)}>
                    <TextField
                      inputMode="numeric"
                      data-testid={`limit-${field}`}
                      placeholder={t('saas.unlimited')}
                      value={limits[field]}
                      onChange={(event) => setLimits({ ...limits, [field]: event.target.value })}
                    />
                  </Field>
                ))}
              </div>
              <FieldError>{parsedLimits === null ? t('freeAccess.limitsInvalid') : undefined}</FieldError>
            </fieldset>
          </>
        ) : null}

        {mode === 'convert' ? (
          <div className={section}>
            <div className="grid items-start gap-3 sm:grid-cols-2">
              <Field label={t('saas.billingCycle')}>
                <Select value={cycle} onChange={(event) => setCycle(event.target.value as 'monthly' | 'yearly')}>
                  <option value="monthly">{t('companies.monthly')}</option>
                  <option value="yearly">{t('companies.yearly')}</option>
                </Select>
              </Field>
              <Field label={t('freeAccess.paymentReference')}>
                <TextField data-testid="free-access-reference" maxLength={120} value={reference} onChange={(event) => setReference(event.target.value)} />
              </Field>
            </div>
          </div>
        ) : null}

        <div className={section}>
          <Field label={t('freeAccess.reason')} required help={t('freeAccess.reasonHint')}>
            <TextField data-testid="free-access-reason" maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />
          </Field>
        </div>
        {notice ? <div ref={noticeRef}><Alert tone="bad">{notice}</Alert></div> : null}
      </div>
    </Modal>
  )
}
