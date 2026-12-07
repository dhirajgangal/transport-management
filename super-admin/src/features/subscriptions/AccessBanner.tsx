import { CircleDollarSign, Clock3, Gift, Infinity as InfinityIcon, OctagonAlert, type LucideIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import type { AccessType } from '@/api/complimentary'
import { cardStyles } from '@/components/ui'
import { cn } from '@/lib/cn'

const looks: Record<AccessType, { icon: LucideIcon; tone: string }> = {
  paid: { icon: CircleDollarSign, tone: 'bg-success-soft text-success' },
  lifetime: { icon: InfinityIcon, tone: 'bg-info-soft text-info' },
  complimentary: { icon: Gift, tone: 'bg-info-soft text-info' },
  trial: { icon: Clock3, tone: 'bg-warning-soft text-warning' },
  pending_payment: { icon: Clock3, tone: 'bg-warning-soft text-warning' },
  past_due: { icon: OctagonAlert, tone: 'bg-danger-soft text-danger' },
  expired: { icon: OctagonAlert, tone: 'bg-danger-soft text-danger' },
  suspended: { icon: OctagonAlert, tone: 'bg-danger-soft text-danger' },
  cancelled: { icon: OctagonAlert, tone: 'bg-danger-soft text-danger' },
  none: { icon: CircleDollarSign, tone: 'bg-hover text-muted' },
}

/** The first thing on the page: what kind of access this company has, and until when. */
export function AccessBanner({ type, detail, action }: { type: AccessType; detail: ReactNode; action?: ReactNode }) {
  const { t } = useTranslation()
  const { icon: Icon, tone } = looks[type] ?? looks.none
  return (
    <section className={cn(cardStyles, 'flex flex-wrap items-center gap-3 px-4 py-3')} data-testid="access-banner">
      <span aria-hidden="true" className={cn('grid size-11 shrink-0 place-items-center rounded-control', tone)}><Icon className="size-5" /></span>
      <div className="min-w-0 flex-1">
        <p className="text-lg font-bold">{t(`freeAccess.access.${type}`, { defaultValue: type })}</p>
        <p className="text-sm text-muted">{detail}</p>
      </div>
      {action}
    </section>
  )
}
