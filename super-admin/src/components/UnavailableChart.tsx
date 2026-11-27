import { useTranslation } from 'react-i18next'

/** No scale and no series. A time-series endpoint does not exist. */
export function UnavailableChart() {
  const { t } = useTranslation()
  return (
    <div
      className="grid h-44 place-items-center rounded-[12px] border border-dashed border-[var(--line)] bg-[var(--canvas)] px-6 text-center"
      role="img"
      aria-label={t('dashboard.chartMissing')}
    >
      <p className="max-w-sm text-sm text-[var(--muted)]">{t('dashboard.chartMissing')}</p>
    </div>
  )
}
