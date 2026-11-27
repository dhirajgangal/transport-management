import { useTranslation } from 'react-i18next'
import { Badge } from '@/components/ui'

export type AvailabilityKind = 'planned' | 'synthetic' | 'live' | 'available' | 'implemented'

export function FeatureAvailability({ kind }: { kind: AvailabilityKind }) {
  const { t } = useTranslation()
  const tone = kind === 'available' ? 'ok' : kind === 'synthetic' ? 'warn' : 'neutral'
  return <Badge tone={tone}>{t(`feature.${kind}`)}</Badge>
}
