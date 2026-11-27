import { useTranslation } from 'react-i18next'
import { DecimalValue } from '@/components/DecimalValue'
import type { VersionDraft } from '@/features/plans/entitlements'

const limitKeys = ['limit_vehicles', 'limit_drivers', 'limit_users', 'limit_storage_bytes'] as const

export function PlanPreview({
  name,
  code,
  draft,
  features,
}: {
  name: string
  code: string
  draft: VersionDraft
  features: Array<{ code: string; name: string }>
}) {
  const { t } = useTranslation()
  const currency = draft.currency.trim().toUpperCase()
  const shownName = name.trim() || t('common.unknown')
  const shownCode = code.trim() || t('common.unknown')
  const names = new Map(features.map((feature) => [feature.code, feature.name]))
  const benefits = draft.feature_codes.filter((featureCode) => featureCode !== 'fastag.sync.synthetic')
  const trialDays = draft.trial_days.trim()

  return (
    <section data-testid="plan-preview" className="overflow-hidden rounded-[15px] border border-[var(--line)] bg-[var(--surface)] shadow-[0_3px_12px_#142c4a08]">
      <header className="border-b border-[var(--line)] bg-[var(--field)] px-5 py-4">
        <p className="text-[11px] font-semibold tracking-[0.14em] text-[var(--muted)] uppercase">{t('plans.preview')}</p>
        <h2 className="mt-1 text-xl font-semibold text-[var(--ink)]">{shownName}</h2>
        <p className="mt-1 text-sm text-[var(--muted)]">{shownCode}</p>
      </header>
      <div className="grid gap-3 p-5 sm:grid-cols-2">
        <PriceTile label={t('plans.monthly')} value={draft.price_monthly} currency={currency} />
        <PriceTile label={t('plans.yearly')} value={draft.price_yearly} currency={currency} />
      </div>
      <div className="grid gap-4 px-5 pb-5 lg:grid-cols-2">
        <div className="rounded-[12px] border border-[var(--line)] p-4">
          <h3 className="text-sm font-semibold">{t('plans.trialSection')}</h3>
          <p className="mt-2 text-sm">{draft.trial_enabled ? t('plans.trialOn') : t('plans.trialOff')}</p>
          {draft.trial_enabled ? (
            <p className="mt-1 text-sm text-[var(--muted)]">
              {t('plans.trialDays')}: {trialDays || t('common.unknown')}
            </p>
          ) : null}
        </div>
        <div className="rounded-[12px] border border-[var(--line)] p-4">
          <h3 className="text-sm font-semibold">{t('plans.limits')}</h3>
          <dl className="mt-2 space-y-1 text-sm">
            {limitKeys.map((key) => (
              <div key={key} className="flex items-baseline justify-between gap-3">
                <dt className="text-[var(--muted)]">{t(`plans.${key}`)}</dt>
                <dd className="font-medium">{draft[key].trim() || t('plans.unlimited')}</dd>
              </div>
            ))}
          </dl>
        </div>
      </div>
      <div className="border-t border-[var(--line)] px-5 py-4">
        <h3 className="text-sm font-semibold">{t('plans.entitlements')}</h3>
        {benefits.length > 0 ? (
          <ul className="mt-3 flex flex-wrap gap-2">
            {benefits.map((featureCode) => (
              <li key={featureCode} className="rounded-full bg-[#e8f1fc] px-2.5 py-1 text-xs font-medium text-primary dark:bg-[#23405f] dark:text-[#dbeafe]">
                {names.get(featureCode) ?? featureCode}
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-2 text-sm text-[var(--muted)]">{t('plans.noBenefits')}</p>
        )}
        <p className="mt-3 text-xs text-[var(--muted)]">{t('plans.previewNote')}</p>
      </div>
    </section>
  )
}

function PriceTile({ label, value, currency }: { label: string; value: string; currency: string }) {
  return (
    <div className="rounded-[12px] border border-[var(--line)] bg-[var(--field)] px-4 py-3">
      <p className="text-xs font-semibold tracking-wide text-[var(--muted)] uppercase">{label}</p>
      <p className="mt-1 text-lg font-semibold text-[var(--ink)]">
        <DecimalValue value={value.trim() || null} currency={currency || null} />
      </p>
    </div>
  )
}
