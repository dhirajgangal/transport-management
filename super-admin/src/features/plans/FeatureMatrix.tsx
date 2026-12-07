import { useTranslation } from 'react-i18next'
import type { SaasFeature } from '@/api/types'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { Badge } from '@/components/ui'
import { canGrantOnPlan, featureKind } from '@/features/plans/entitlements'
import { featureGroupName, featureName } from '@/features/plans/featureName'
import { cn } from '@/lib/cn'

export function FeatureMatrix({
  features,
  selected,
  onToggle,
  disabled,
}: {
  features: SaasFeature[]
  selected: string[]
  onToggle?: (code: string) => void
  disabled?: boolean
}) {
  const { t } = useTranslation()
  const groups = new Map<string, SaasFeature[]>()
  for (const feature of features) {
    const key = feature.module_group?.trim() || t('plans.moduleOther')
    const rows = groups.get(key) ?? []
    rows.push(feature)
    groups.set(key, rows)
  }

  return (
    <div className="space-y-4">
      {[...groups.entries()].map(([module, rows]) => (
        <fieldset key={module} className="min-w-0">
          <legend className="mb-2 text-2xs font-semibold tracking-wide text-muted uppercase">{featureGroupName(t, module)}</legend>
          <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {rows.map((feature) => {
              const kind = featureKind(feature)
              const grantable = canGrantOnPlan(feature)
              const checked = selected.includes(feature.code)
              return (
                <li key={feature.code} className={cn('rounded-control border p-3 text-sm', checked ? 'border-primary/40 bg-subtle' : 'border-line')} data-testid={`feature-${feature.code}`}>
                  <label className="flex items-start gap-3">
                    <input
                      type="checkbox"
                      className="mt-1"
                      checked={checked}
                      disabled={disabled || !grantable || !onToggle}
                      onChange={() => onToggle?.(feature.code)}
                    />
                    <span className="min-w-0 flex-1">
                      <span className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{featureName(t, feature)}</span>
                        {grantable
                          ? <Badge tone={checked ? 'ok' : 'neutral'}>{t(`saas.featureState.${checked ? 'enabled' : 'disabled'}`)}</Badge>
                          : <FeatureAvailability kind={kind} />}
                      </span>
                      <span className="mt-0.5 block text-xs text-muted">{feature.code}</span>
                      {kind === 'synthetic' ? <span className="mt-1 block text-xs">{t('plans.syntheticExcluded')}</span> : null}
                      {kind === 'planned' ? <span className="mt-1 block text-xs">{t('plans.plannedLocked')}</span> : null}
                    </span>
                  </label>
                </li>
              )
            })}
          </ul>
        </fieldset>
      ))}
    </div>
  )
}
