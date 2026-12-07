import { useTranslation } from 'react-i18next'
import { cardStyles } from '@/components/ui'
import { cn } from '@/lib/cn'
import { limitKind, limitLabel, usageWidth, type LimitKind } from '@/features/subscriptions/limits'

export function UsageMeter({
  label,
  used,
  limit,
  testId,
  format = String,
}: {
  label: string
  used: number | null | undefined
  limit: number | null | undefined
  testId: string
  format?: (value: number) => string
}) {
  const { t } = useTranslation()
  const kind: LimitKind = limitKind(used, limit)
  const width = usageWidth(used, limit)
  const limitText = typeof limit === 'number' ? format(limit) : limitLabel(limit, t('saas.unlimited'), t('saas.unknownLimit'))
  const usedText = used === null || used === undefined ? t('saas.unknownLimit') : format(used)
  const tone = kind === 'over' ? 'bg-danger' : 'bg-primary'

  return (
    <article className={cn(cardStyles, 'px-4 py-3')} data-testid={testId}>
      <div className="flex items-baseline justify-between gap-3">
        <p className="text-xs font-medium text-muted">{label}</p>
        {kind === 'unlimited' ? null : <p className={cn('text-2xs', kind === 'over' ? 'font-semibold text-danger' : 'text-muted')}>{t(`usage.state.${kind}`)}</p>}
      </div>
      <p className="mt-1.5 text-xl font-bold tabular-nums">
        {usedText}
        <span className="ml-1 text-xs font-normal text-muted">{typeof limit === 'number' ? t('usage.ofLimit', { limit: limitText }) : t('usage.noLimit', { limit: limitText })}</span>
      </p>
      {width === null ? null : (
        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-line">
          <div className={`h-full rounded-full ${tone}`} style={{ width: `${width}%` }} />
        </div>
      )}
    </article>
  )
}
