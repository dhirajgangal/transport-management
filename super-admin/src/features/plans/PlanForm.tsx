import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import type { FieldErrors } from '@/api/errors'
import type { SaasFeature, SaasPlanVersion } from '@/api/types'
import { DecimalValue } from '@/components/DecimalValue'
import { Badge, Button, Card, FieldError, TextField } from '@/components/ui'
import { FeatureMatrix } from '@/features/plans/FeatureMatrix'
import {
  emptyVersionDraft,
  invalidPlanNumbers,
  moneyError,
  type VersionDraft,
} from '@/features/plans/entitlements'
import { formatKolkata } from '@/lib/datetime'

const fieldClass = 'w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-sm text-[var(--ink)]'

export type PlanFormValues = {
  name: string
  code: string
  description: string
  status: 'active' | 'archived'
  draft: VersionDraft
}

export function PlanForm({
  formKey,
  initial,
  codeLocked,
  features,
  pending,
  saved,
  apiFieldErrors,
  apiMessage,
  versions,
  disabled,
  onSave,
  onDirty,
}: {
  formKey: string
  initial: PlanFormValues
  codeLocked: boolean
  features: SaasFeature[]
  pending: boolean
  saved: boolean
  apiFieldErrors?: FieldErrors
  apiMessage?: string | null
  versions?: SaasPlanVersion[]
  disabled?: boolean
  onSave: (values: PlanFormValues) => void
  onDirty: () => void
}) {
  const { t, i18n } = useTranslation()
  const incoming = useRef(initial)
  incoming.current = initial
  const [values, setValues] = useState(initial)
  const [local, setLocal] = useState<Partial<Record<string, string>>>({})

  useEffect(() => {
    setValues(incoming.current)
    setLocal({})
  }, [formKey])

  function update(patch: Partial<PlanFormValues>, draft?: Partial<VersionDraft>) {
    onDirty()
    setValues((current) => ({
      ...current,
      ...patch,
      draft: draft ? { ...current.draft, ...draft } : current.draft,
    }))
  }

  function message(field: string) {
    return local[field] ?? apiFieldErrors?.[field]?.[0] ?? apiFieldErrors?.[`version.${field}`]?.[0]
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault()
    const nextLocal: Partial<Record<string, string>> = {}
    const draft = {
      ...values.draft,
      price_monthly: values.draft.price_monthly.replace(/[₹,\s]/g, ''),
      price_yearly: values.draft.price_yearly.replace(/[₹,\s]/g, ''),
      currency: values.draft.currency.trim().toUpperCase() || 'INR',
    }
    if (!values.name.trim()) nextLocal.name = t('plans.requiredName')
    if (!codeLocked && !values.code.trim()) nextLocal.code = t('plans.requiredCode')
    if (!/^[A-Za-z]{3}$/.test(draft.currency)) nextLocal.currency = t('plans.decimalInvalid')
    if (moneyError(draft.price_monthly)) nextLocal.price_monthly = t('plans.decimalInvalid')
    if (moneyError(draft.price_yearly)) nextLocal.price_yearly = t('plans.decimalInvalid')
    if (draft.trial_enabled && !/^[1-9]\d*$/.test(draft.trial_days.trim())) nextLocal.trial_days = t('plans.trialRequired')
    if (invalidPlanNumbers({ ...draft, trial_enabled: false, trial_days: '' })) {
      nextLocal.limit_vehicles = t('plans.invalidLimit')
      nextLocal.limit_storage_bytes = t('plans.invalidLimit')
    }
    setLocal(nextLocal)
    if (Object.keys(nextLocal).length > 0) return
    onSave({ ...values, name: values.name.trim(), code: values.code.trim(), description: values.description.trim(), draft })
  }

  const storageLabel = values.draft.storage_unit === 'bytes' ? t('plans.storageBytes') : t('plans.storageGb')

  return (
    <form className="space-y-4" onSubmit={onSubmit}>
      <p className="rounded-[12px] border border-[#bfdbfe] bg-[#eff6ff] px-4 py-3 text-sm text-[var(--ink)]">{t('plans.migrationNote')}</p>
      {saved ? <p role="status" className="rounded-[12px] border border-[#059669] bg-[#ecfdf5] px-4 py-3 text-sm text-[#065f46]">{t('plans.saved')}</p> : null}
      {apiMessage || Object.keys(local).length > 0 ? (
        <div role="alert" className="rounded-[12px] border border-[var(--danger)] px-4 py-3 text-sm text-[var(--danger)]">
          {apiMessage ?? t('plans.sectionErrors')}
        </div>
      ) : null}
      <fieldset disabled={disabled} className="m-0 min-w-0 space-y-4 border-0 p-0">
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <Card title={t('plans.basics')}>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="text-sm">
              {t('plans.name')}
              <TextField aria-label={t('plans.name')} value={values.name} onChange={(event) => update({ name: event.target.value })} />
              <FieldError>{message('name')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.code')}
              <TextField aria-label={t('plans.code')} value={values.code} disabled={codeLocked} onChange={(event) => update({ code: event.target.value })} />
              <span className="text-xs text-[var(--muted)]">{codeLocked ? t('plans.codeLocked') : null}</span>
              <FieldError>{message('code')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.monthly')}
              <TextField inputMode="decimal" aria-label={t('plans.monthly')} value={values.draft.price_monthly} onChange={(event) => update({}, { price_monthly: event.target.value })} />
              <FieldError>{message('price_monthly')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.yearly')}
              <TextField inputMode="decimal" aria-label={t('plans.yearly')} value={values.draft.price_yearly} onChange={(event) => update({}, { price_yearly: event.target.value })} />
              <FieldError>{message('price_yearly')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.currency')}
              <TextField aria-label={t('plans.currency')} maxLength={3} value={values.draft.currency} onChange={(event) => update({}, { currency: event.target.value })} />
              <FieldError>{message('currency')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.availability')}
              <select className={fieldClass} aria-label={t('plans.availability')} value={values.status} onChange={(event) => update({ status: event.target.value as 'active' | 'archived' })}>
                <option value="active">{t('status.active')}</option>
                <option value="archived">{t('plans.archived')}</option>
              </select>
            </label>
            <label className="text-sm sm:col-span-2">
              {t('plans.description')}
              <TextField aria-label={t('plans.description')} value={values.description} onChange={(event) => update({ description: event.target.value })} />
            </label>
          </div>
        </Card>
        <Card title={t('plans.limits')}>
          <div className="grid gap-3 sm:grid-cols-2">
            <Limit label={t('plans.vehicles')} field="limit_vehicles" values={values.draft} message={message('limit_vehicles')} onChange={(value) => update({}, { limit_vehicles: value })} />
            <Limit label={t('plans.members')} field="limit_users" values={values.draft} message={message('limit_users')} onChange={(value) => update({}, { limit_users: value })} />
            <Limit label={t('plans.limit_drivers')} field="limit_drivers" values={values.draft} message={message('limit_drivers')} onChange={(value) => update({}, { limit_drivers: value })} />
            <label className="text-sm">
              {storageLabel}
              <TextField inputMode="numeric" aria-label={storageLabel} placeholder={t('plans.unlimited')} value={values.draft.limit_storage_bytes} onChange={(event) => update({}, { limit_storage_bytes: event.target.value })} />
              <span className="text-xs text-[var(--muted)]">{t('plans.storageHint')}</span>
              <FieldError>{message('limit_storage_bytes')}</FieldError>
            </label>
            <label className="text-sm">
              {t('plans.trialEnabled')}
              <select className={fieldClass} aria-label={t('plans.trialEnabled')} value={values.draft.trial_enabled ? 'yes' : 'no'} onChange={(event) => update({}, { trial_enabled: event.target.value === 'yes' })}>
                <option value="no">{t('plans.trialNo')}</option>
                <option value="yes">{t('plans.trialYes')}</option>
              </select>
            </label>
            <label className="text-sm">
              {t('plans.trialDays')}
              <TextField inputMode="numeric" aria-label={t('plans.trialDays')} disabled={!values.draft.trial_enabled} value={values.draft.trial_days} onChange={(event) => update({}, { trial_days: event.target.value })} />
              <span className="text-xs text-[var(--muted)]">{t('plans.trialHint')}</span>
              <FieldError>{message('trial_days')}</FieldError>
            </label>
          </div>
        </Card>
      </div>
      <Card title={t('plans.entitlements')}>
        <FeatureMatrix
          features={features}
          selected={values.draft.feature_codes}
          onToggle={(code) => {
            const feature_codes = values.draft.feature_codes.includes(code)
              ? values.draft.feature_codes.filter((item) => item !== code)
              : [...values.draft.feature_codes, code]
            update({}, { feature_codes })
          }}
        />
      </Card>
      </fieldset>
      {versions ? (
        <Card title={t('plans.history')}>
          <p className="mb-3 text-sm text-[var(--muted)]">{t('plans.historyNote')}</p>
          <div className="overflow-x-auto" data-testid="version-history">
            <table className="w-full min-w-[36rem] text-left text-sm">
              <thead>
                <tr>
                  <th className="p-2">{t('plans.version')}</th>
                  <th className="p-2">{t('plans.monthly')}</th>
                  <th className="p-2">{t('plans.yearly')}</th>
                  <th className="p-2">{t('plans.effective')}</th>
                  <th className="p-2">{t('plans.status')}</th>
                </tr>
              </thead>
              <tbody>
                {[...versions].sort((a, b) => b.version_number - a.version_number).map((version) => (
                  <tr key={version.id} className="border-t border-[var(--line)]">
                    <td className="p-2">{version.version_number}</td>
                    <td className="p-2"><DecimalValue value={version.price_monthly} currency={version.currency} /></td>
                    <td className="p-2"><DecimalValue value={version.price_yearly} currency={version.currency} /></td>
                    <td className="p-2">{formatKolkata(version.effective_from, i18n.language) ?? t('common.unknown')}</td>
                    <td className="p-2"><Badge tone={version.is_current ? 'ok' : 'neutral'}>{version.is_current ? t('plans.current') : t('plans.historical')}</Badge></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {versions.length === 0 ? <p className="text-sm">{t('plans.noVersion')}</p> : null}
        </Card>
      ) : null}
      <div className="flex justify-end gap-2">
        <Button tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]" asChild>
          <Link to="/plans">{t('common.cancel')}</Link>
        </Button>
        <Button type="submit" data-testid="save-plan" disabled={pending || disabled}>
          {pending ? t('plans.saving') : t('plans.savePlan')}
        </Button>
      </div>
    </form>
  )
}

function Limit({
  label,
  field,
  values,
  message,
  onChange,
}: {
  label: string
  field: 'limit_vehicles' | 'limit_drivers' | 'limit_users'
  values: VersionDraft
  message?: string
  onChange: (value: string) => void
}) {
  const { t } = useTranslation()
  return (
    <label className="text-sm">
      {label}
              <TextField id={field} inputMode="numeric" aria-label={label} placeholder={t('plans.unlimited')} value={values[field]} onChange={(event) => onChange(event.target.value)} />
      {message ? <FieldError>{message}</FieldError> : null}
    </label>
  )
}

export const blankPlanForm = (): PlanFormValues => ({
  name: '',
  code: '',
  description: '',
  status: 'active',
  draft: { ...emptyVersionDraft(), currency: 'INR' },
})
