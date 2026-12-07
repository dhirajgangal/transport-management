import { useTranslation } from 'react-i18next'
import type { AccessType } from '@/api/complimentary'
import { StatusPill } from '@/components/platform'

const tones: Record<AccessType, 'neutral' | 'ok' | 'warn' | 'bad'> = {
  paid: 'ok',
  lifetime: 'ok',
  complimentary: 'ok',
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
  return <span data-testid="access-badge" data-access={type}><StatusPill tone={tones[type] ?? 'neutral'}>{t(`freeAccess.access.${type}`, { defaultValue: type })}</StatusPill></span>
}
