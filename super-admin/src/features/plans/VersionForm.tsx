import { useTranslation } from 'react-i18next'
import type { SaasFeature } from '@/api/types'
import { FieldError, TextField } from '@/components/ui'
import type { VersionDraft } from '@/features/plans/entitlements'
import { moneyError } from '@/features/plans/entitlements'
import { FeatureMatrix } from '@/features/plans/FeatureMatrix'

export function VersionForm({
  draft,
  features,
  onChange,
  idPrefix,
  section = 'all',
}: {
  draft: VersionDraft
  features: SaasFeature[]
  onChange: (next: VersionDraft) => void
  idPrefix: string
  section?: 'all' | 'pricing' | 'features'
}) {
  const { t } = useTranslation()
  const set = (patch: Partial<VersionDraft>) => onChange({ ...draft, ...patch })
  const moneyInvalid = moneyError(draft.price_monthly) || moneyError(draft.price_yearly)
  const currencyInvalid = draft.currency.trim() !== '' && !/^[A-Za-z]{3}$/.test(draft.currency.trim())

  const pricing = (
      <div className="space-y-4">
      <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
        <h2 className="mb-3 text-base font-semibold">{t('plans.pricing')}</h2>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="text-sm">
            {t('plans.currency')}
            <TextField aria-label={t('plans.currency')} value={draft.currency} maxLength={3} onChange={(event) => set({ currency: event.target.value })} />
            <span className="text-xs text-[var(--muted)]">{t('plans.currencyHint')}</span>
          </label>
          <label className="text-sm">
            {t('plans.monthly')}
            <TextField inputMode="decimal" aria-label={t('plans.monthly')} value={draft.price_monthly} onChange={(event) => set({ price_monthly: event.target.value })} />
          </label>
          <label className="text-sm">
            {t('plans.yearly')}
            <TextField inputMode="decimal" aria-label={t('plans.yearly')} value={draft.price_yearly} onChange={(event) => set({ price_yearly: event.target.value })} />
          </label>
        </div>
        <FieldError>{moneyInvalid || currencyInvalid ? t('plans.decimalInvalid') : undefined}</FieldError>
      </section>
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
          <h2 className="mb-3 text-base font-semibold">{t('plans.trialSection')}</h2>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={draft.trial_enabled} onChange={(event) => set({ trial_enabled: event.target.checked })} />
            {t('plans.trialEnabled')}
          </label>
          <label className="mt-3 block text-sm">
            {t('plans.trialDays')}
            <TextField inputMode="numeric" aria-label={t('plans.trialDays')} value={draft.trial_days} disabled={!draft.trial_enabled} onChange={(event) => set({ trial_days: event.target.value })} />
            <span className="text-xs text-[var(--muted)]">{t('plans.trialHint')}</span>
          </label>
        </section>
        <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
          <h2 className="mb-3 text-base font-semibold">{t('plans.limits')}</h2>
          <div className="grid gap-3 sm:grid-cols-2">
            {(['limit_vehicles', 'limit_drivers', 'limit_users', 'limit_storage_bytes'] as const).map((key) => (
              <label key={key} className="text-sm">
                {t(`plans.${key}`)}
                <TextField
                  id={`${idPrefix}-${key}`}
                  inputMode="numeric"
                  aria-label={t(`plans.${key}`)}
                  value={draft[key]}
                  placeholder={t('plans.unlimited')}
                  onChange={(event) => set({ [key]: event.target.value })}
                />
              </label>
            ))}
          </div>
        </section>
      </div>
      </div>
  )
  const entitlements = (
      <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
        <h2 className="mb-3 text-base font-semibold">{t('plans.entitlements')}</h2>
        <FeatureMatrix
          features={features}
          selected={draft.feature_codes}
          onToggle={(code) => {
            const feature_codes = draft.feature_codes.includes(code)
              ? draft.feature_codes.filter((item) => item !== code)
              : [...draft.feature_codes, code]
            set({ feature_codes })
          }}
        />
      </section>
  )
  if (section === 'pricing') return pricing
  if (section === 'features') return entitlements
  return (
    <div className="space-y-4">
      {pricing}
      {entitlements}
    </div>
  )
}
