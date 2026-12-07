import { useTranslation } from 'react-i18next'
import type { AccessType } from '@/api/complimentary'
import { StatusBadge, type Tone } from '@/components/ui'

const tones: Record<AccessType, Tone> = {
  paid: 'ok',
  lifetime: 'info',
  complimentary: 'info',
  trial: 'warn',
  pending_payment: 'warn',
  past_due: 'bad',
  expired: 'bad',
  suspended: 'bad',
  cancelled: 'bad',
  none: 'neutral',
}

/** How the company gets access now: paid, trial, complimentary, lifetime free and so on. */
export function AccessBadge({ type }: { type: AccessType }) {
  const { t } = useTranslation()
  return <span data-testid="access-badge" data-access={type}><StatusBadge tone={tones[type] ?? 'neutral'}>{t(`freeAccess.access.${type}`, { defaultValue: type })}</StatusBadge></span>
}
