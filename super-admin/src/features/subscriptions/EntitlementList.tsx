import { useTranslation } from 'react-i18next'
import type { SaasFeature } from '@/api/types'
import { UnavailableState } from '@/components/platform'
import { Badge } from '@/components/ui'
import { featureKind } from '@/features/plans/entitlements'
import { featureName } from '@/features/plans/featureName'

/** Every catalog feature with what the company can actually do with it, as the server enforces it. */
export function EntitlementList({ held, enforced, catalog }: { held: string[]; enforced: boolean; catalog: SaasFeature[] | null }) {
  const { t } = useTranslation()
  const rows = (catalog ?? []).map((feature) => {
    const kind = featureKind(feature)
    const on = kind !== 'planned' && (!enforced || held.includes(feature.code))
    const state = kind === 'planned' ? 'planned' : kind === 'synthetic' ? (on ? 'testOn' : 'testOff') : on ? 'enabled' : 'disabled'
    return { code: feature.code, name: featureName(t, feature), state }
  })
  // A held code the catalog cannot describe yet is never shown as working or not working.
  const unknown = held.filter((code) => !rows.some((row) => row.code === code))

  return (
    <>
      {!enforced ? <p className="mb-3 text-sm" data-testid="entitlements-open">{t('saas.notEnforced')}</p> : null}
      <ul className="grid gap-x-6 sm:grid-cols-2 xl:grid-cols-3">
        {rows.length === 0 && unknown.length === 0 ? <li><UnavailableState label={t('common.unavailable')} /></li> : null}
        {rows.map((row) => (
          <li key={row.code} data-testid={`entitlement-${row.code}`} className="flex items-center justify-between gap-2 border-b border-line py-1.5 text-sm">
            <span className={row.state === 'enabled' ? 'font-medium' : 'text-muted'}>{row.name}</span>
            <Badge tone={row.state === 'enabled' ? 'ok' : row.state === 'testOn' || row.state === 'testOff' ? 'warn' : 'neutral'}>{t(`saas.featureState.${row.state}`)}</Badge>
          </li>
        ))}
        {unknown.map((code) => (
          <li key={code} className="border-b border-line py-1.5 text-sm">{code} · {t('common.unknown')}</li>
        ))}
      </ul>
    </>
  )
}
