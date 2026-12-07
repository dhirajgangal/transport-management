import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import type { FieldErrors } from '@/api/errors'
import type { SaasFeature, SaasPlanVersion } from '@/api/types'
import { DecimalValue } from '@/components/DecimalValue'
import { DataTable, FormActions } from '@/components/platform'
import { Alert, Button, Card, EmptyState, Field, Select, StatusBadge, TextField } from '@/components/ui'
import { FeatureMatrix } from '@/features/plans/FeatureMatrix'
import {
  emptyVersionDraft,
  invalidPlanNumbers,
  moneyError,
  type VersionDraft,
} from '@/features/plans/entitlements'
import { formatKolkata } from '@/lib/datetime'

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
    <form className="space-y-3" onSubmit={onSubmit} noValidate>
      <Alert tone="info">{t('plans.migrationNote')}</Alert>
      {saved ? <Alert tone="ok">{t('plans.saved')}</Alert> : null}
      {apiMessage || Object.keys(local).length > 0 ? <Alert tone="bad">{apiMessage ?? t('plans.sectionErrors')}</Alert> : null}
      <nav aria-label={t('formNav.label')} className="flex flex-wrap gap-1">
        {([['plan-basics', t('plans.basics')], ['plan-limits', t('plans.limits')], ['plan-features', t('plans.entitlements')], ...(versions ? [['plan-history', t('plans.history')]] : [])] as Array<[string, string]>).map(([id, label]) => (
          <Button key={id} type="button" size="sm" tone="secondary" onClick={() => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })}>{label}</Button>
        ))}
      </nav>
      <fieldset disabled={disabled} className="m-0 min-w-0 space-y-3 border-0 p-0">
      <div className="grid items-start gap-3 lg:grid-cols-2">
        <div id="plan-basics" className="scroll-mt-16"><Card title={t('plans.basics')}>
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('plans.name')} required error={message('name')}>
              <TextField aria-label={t('plans.name')} required value={values.name} onChange={(event) => update({ name: event.target.value })} />
            </Field>
            <Field label={t('plans.code')} required help={codeLocked ? t('plans.codeLocked') : null} error={message('code')}>
              <TextField aria-label={t('plans.code')} required value={values.code} disabled={codeLocked} onChange={(event) => update({ code: event.target.value })} />
            </Field>
            <Field label={t('plans.monthly')} error={message('price_monthly')}>
              <TextField inputMode="decimal" aria-label={t('plans.monthly')} value={values.draft.price_monthly} onChange={(event) => update({}, { price_monthly: event.target.value })} />
            </Field>
            <Field label={t('plans.yearly')} error={message('price_yearly')}>
              <TextField inputMode="decimal" aria-label={t('plans.yearly')} value={values.draft.price_yearly} onChange={(event) => update({}, { price_yearly: event.target.value })} />
            </Field>
            <Field label={t('plans.currency')} error={message('currency')}>
              <TextField aria-label={t('plans.currency')} maxLength={3} value={values.draft.currency} onChange={(event) => update({}, { currency: event.target.value })} />
            </Field>
            <Field label={t('plans.availability')}>
              <Select aria-label={t('plans.availability')} value={values.status} onChange={(event) => update({ status: event.target.value as 'active' | 'archived' })}>
                <option value="active">{t('status.active')}</option>
                <option value="archived">{t('plans.archived')}</option>
              </Select>
            </Field>
            <Field label={t('plans.description')} className="sm:col-span-2">
              <TextField aria-label={t('plans.description')} value={values.description} onChange={(event) => update({ description: event.target.value })} />
            </Field>
          </div>
        </Card></div>
        <div id="plan-limits" className="scroll-mt-16"><Card title={t('plans.limits')}>
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Limit label={t('plans.vehicles')} field="limit_vehicles" values={values.draft} message={message('limit_vehicles')} onChange={(value) => update({}, { limit_vehicles: value })} />
            <Limit label={t('plans.members')} field="limit_users" values={values.draft} message={message('limit_users')} onChange={(value) => update({}, { limit_users: value })} />
            <Limit label={t('plans.limit_drivers')} field="limit_drivers" values={values.draft} message={message('limit_drivers')} onChange={(value) => update({}, { limit_drivers: value })} />
            <Field label={storageLabel} help={t('plans.storageHint')} error={message('limit_storage_bytes')}>
              <TextField inputMode="numeric" aria-label={storageLabel} placeholder={t('plans.unlimited')} value={values.draft.limit_storage_bytes} onChange={(event) => update({}, { limit_storage_bytes: event.target.value })} />
            </Field>
            <Field label={t('plans.trialEnabled')}>
              <Select aria-label={t('plans.trialEnabled')} value={values.draft.trial_enabled ? 'yes' : 'no'} onChange={(event) => update({}, { trial_enabled: event.target.value === 'yes' })}>
                <option value="no">{t('plans.trialNo')}</option>
                <option value="yes">{t('plans.trialYes')}</option>
              </Select>
            </Field>
            {values.draft.trial_enabled ? (
              <Field label={t('plans.trialDays')} required help={t('plans.trialHint')} error={message('trial_days')}>
                <TextField inputMode="numeric" aria-label={t('plans.trialDays')} required value={values.draft.trial_days} onChange={(event) => update({}, { trial_days: event.target.value })} />
              </Field>
            ) : null}
          </div>
        </Card></div>
      </div>
      <div id="plan-features" className="scroll-mt-16"><Card title={t('plans.entitlements')}>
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
      </Card></div>
      </fieldset>
      {versions ? (
        <DataTable id="plan-history" className="scroll-mt-16" title={t('plans.history')} note={t('plans.historyNote')}>
          <div data-testid="version-history">
            {versions.length > 0 ? (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>{t('plans.version')}</th>
                    <th className="num">{t('plans.monthly')}</th>
                    <th className="num">{t('plans.yearly')}</th>
                    <th>{t('plans.effective')}</th>
                    <th>{t('plans.status')}</th>
                  </tr>
                </thead>
                <tbody>
                  {[...versions].sort((a, b) => b.version_number - a.version_number).map((version) => (
                    <tr key={version.id}>
                      <td>{version.version_number}</td>
                      <td className="num"><DecimalValue value={version.price_monthly} currency={version.currency} /></td>
                      <td className="num"><DecimalValue value={version.price_yearly} currency={version.currency} /></td>
                      <td className="nowrap">{formatKolkata(version.effective_from, i18n.language) ?? t('common.unknown')}</td>
                      <td><StatusBadge tone={version.is_current ? 'ok' : 'neutral'}>{version.is_current ? t('plans.current') : t('plans.historical')}</StatusBadge></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : <div className="border-t border-line"><EmptyState compact title={t('plans.noVersion')} /></div>}
          </div>
        </DataTable>
      ) : null}
      <FormActions>
        <Button tone="ghost" asChild>
          <Link to="/plans">{t('common.cancel')}</Link>
        </Button>
        <Button type="submit" data-testid="save-plan" loading={pending} disabled={disabled}>
          {pending ? t('plans.saving') : t('plans.savePlan')}
        </Button>
      </FormActions>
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
    <Field label={label} error={message}>
      <TextField id={field} inputMode="numeric" aria-label={label} placeholder={t('plans.unlimited')} value={values[field]} onChange={(event) => onChange(event.target.value)} />
    </Field>
  )
}

export const blankPlanForm = (): PlanFormValues => ({
  name: '',
  code: '',
  description: '',
  status: 'active',
  draft: { ...emptyVersionDraft(), currency: 'INR' },
})
