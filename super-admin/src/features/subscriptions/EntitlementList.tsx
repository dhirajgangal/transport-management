import { useTranslation } from 'react-i18next'
import type { SaasFeature } from '@/api/types'
import { UnavailableState } from '@/components/platform'
import { Badge } from '@/components/ui'
import { featureKind } from '@/features/plans/entitlements'

/** Every catalog feature with what the company can actually do with it, as the server enforces it. */
export function EntitlementList({ held, enforced, catalog }: { held: string[]; enforced: boolean; catalog: SaasFeature[] | null }) {
  const { t } = useTranslation()
  const rows = (catalog ?? []).map((feature) => {
    const kind = featureKind(feature)
    const on = kind !== 'planned' && (!enforced || held.includes(feature.code))
    const state = kind === 'planned' ? 'planned' : kind === 'synthetic' ? (on ? 'testOn' : 'testOff') : on ? 'enabled' : 'disabled'
    return { code: feature.code, name: feature.name, state }
  })
  // A held code the catalog cannot describe yet is never shown as working or not working.
  const unknown = held.filter((code) => !rows.some((row) => row.code === code))

  return (
    <>
      {!enforced ? <p className="mb-3 text-sm" data-testid="entitlements-open">{t('saas.notEnforced')}</p> : null}
      <ul className="flex flex-wrap gap-2">
        {rows.length === 0 && unknown.length === 0 ? <li><UnavailableState label={t('common.unavailable')} /></li> : null}
        {rows.map((row) => (
          <li key={row.code} data-testid={`entitlement-${row.code}`} className="flex items-center gap-2 rounded-full border border-[var(--line)] px-3 py-1 text-xs">
            <span className={row.state === 'enabled' ? 'font-semibold' : 'text-[var(--muted)]'}>{row.name}</span>
            <Badge tone={row.state === 'enabled' ? 'ok' : row.state === 'testOn' || row.state === 'testOff' ? 'warn' : 'neutral'}>{t(`saas.featureState.${row.state}`)}</Badge>
          </li>
        ))}
        {unknown.map((code) => (
          <li key={code} className="rounded-full border border-[var(--line)] px-3 py-1 text-xs">{code} · {t('common.unknown')}</li>
        ))}
      </ul>
    </>
  )
}
