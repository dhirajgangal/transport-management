import { useTranslation } from 'react-i18next'

/** No scale and no series: shown when there is no history to draw. */
export function UnavailableChart() {
  const { t } = useTranslation()
  return (
    <div
      className="grid h-40 place-items-center rounded-control border border-dashed border-line-strong bg-subtle px-6 text-center"
      role="img"
      aria-label={t('dashboard.chartMissing')}
    >
      <p className="max-w-sm text-sm text-muted">{t('dashboard.chartMissing')}</p>
    </div>
  )
}
