import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { SaasPlan } from '@/api/types'
import { TextField } from '@/components/ui'

export function PlanPicker({
  plans,
  value,
  onChange,
  disabled,
}: {
  plans: SaasPlan[]
  value: string
  onChange: (planId: string) => void
  disabled?: boolean
}) {
  const { t } = useTranslation()
  const [query, setQuery] = useState('')
  const rows = useMemo(() => {
    const needle = query.trim().toLowerCase()
    return plans.filter((plan) => {
      if (plan.status === 'archived') return false
      if (needle === '') return true
      return plan.name.toLowerCase().includes(needle) || plan.code.toLowerCase().includes(needle)
    })
  }, [plans, query])

  return (
    <div className="grid gap-2">
      <TextField
        value={query}
        disabled={disabled}
        placeholder={t('companies.searchPlans')}
        aria-label={t('companies.searchPlans')}
        onChange={(event) => setQuery(event.target.value)}
      />
      <select
        className="w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-sm"
        value={value}
        disabled={disabled}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">{t('companies.noPlan')}</option>
        {rows.map((plan) => {
          const version = plan.current_version
          const price = version?.price_monthly ? `${version.price_monthly} ${version.currency ?? ''}`.trim() : ''
          const trial = version?.trial_enabled ? ` · ${t('companies.startTrial')} ${version.trial_days ?? ''}` : ''
          return (
            <option key={plan.id} value={String(plan.id)}>
              {plan.name} ({plan.code}){price ? ` · ${price}` : ''}{trial}
            </option>
          )
        })}
      </select>
    </div>
  )
}
