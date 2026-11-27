import { useTranslation } from 'react-i18next'
import { limitKind, limitLabel, usageWidth, type LimitKind } from '@/features/subscriptions/limits'

export function UsageMeter({
  label,
  used,
  limit,
  testId,
}: {
  label: string
  used: number | null | undefined
  limit: number | null | undefined
  testId: string
}) {
  const { t } = useTranslation()
  const kind: LimitKind = limitKind(used, limit)
  const width = usageWidth(used, limit)
  const limitText = limitLabel(limit, t('saas.unlimited'), t('saas.unknownLimit'))
  const usedText = used === null || used === undefined ? t('saas.unknownLimit') : String(used)
  const tone = kind === 'over' ? 'bg-danger' : 'bg-primary'

  return (
    <article className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3" data-testid={testId}>
      <div className="flex items-baseline justify-between gap-3">
        <p className="text-sm text-[var(--muted)]">{label}</p>
        <p className="text-xs text-[var(--muted)]">{t(`saas.${kind === 'unknown' ? 'unknownLimit' : kind}`)}</p>
      </div>
      <p className="mt-2 text-lg font-semibold tabular-nums">
        {usedText}
        <span className="ml-1 text-xs font-normal text-[var(--muted)]">{t('saas.ofLimit', { limit: limitText })}</span>
      </p>
      {width === null ? null : (
        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-[var(--line)]">
          <div className={`h-full ${tone}`} style={{ width: `${width}%` }} />
        </div>
      )}
    </article>
  )
}
