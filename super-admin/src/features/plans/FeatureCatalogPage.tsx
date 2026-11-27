import { Fragment } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { listFeatures, listPlans } from '@/api/saas'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { DataTableCard, PlatformPageHeader } from '@/components/platform'
import { ErrorState, Skeleton } from '@/components/ui'
import { canGrantOnPlan, featureKind } from '@/features/plans/entitlements'

export function FeatureCatalogPage() {
  const { t } = useTranslation()
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const rows = features.data?.data.features ?? []
  const planRows = plans.data?.data.plans ?? []
  const groups = new Map<string, typeof rows>()
  for (const feature of rows) {
    const key = feature.module_group?.trim() || t('plans.moduleOther')
    const bucket = groups.get(key) ?? []
    bucket.push(feature)
    groups.set(key, bucket)
  }

  return (
    <div className="space-y-4">
      <PlatformPageHeader eyebrow={t('plans.eyebrow')} title={t('plans.catalogTitle')} description={t('plans.catalogHelp')} />
      <DataTableCard title={t('plans.catalogTitle')} note={t('plans.recordsNote')}>
        {features.isLoading || plans.isLoading ? <Skeleton className="h-40" /> : null}
        {features.isError || plans.isError ? (
          <ErrorState
            message={
              (features.error instanceof ApiRequestError && features.error.message)
              || (plans.error instanceof ApiRequestError && plans.error.message)
              || t('common.error')
            }
            onRetry={() => {
              void features.refetch()
              void plans.refetch()
            }}
            retryLabel={t('common.retry')}
          />
        ) : null}
        <div className="data-frame">
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('plans.name')}</th>
                <th>{t('plans.availability')}</th>
                {planRows.map((plan) => <th key={plan.id}>{plan.name}</th>)}
              </tr>
            </thead>
            <tbody>
              {[...groups.entries()].map(([module, moduleRows]) => (
                <Fragment key={module}>
                  <tr>
                    <th scope="colgroup" colSpan={2 + planRows.length}>{module}</th>
                  </tr>
                  {moduleRows.map((feature) => {
                    const kind = featureKind(feature)
                    const grantable = canGrantOnPlan(feature)
                    return (
                      <tr key={feature.code} data-testid={`catalog-${feature.code}`}>
                        <td>
                          <div className="font-medium">{feature.name}</div>
                          <div className="text-xs text-[var(--muted)]">{feature.code}</div>
                        </td>
                        <td><FeatureAvailability kind={kind} /></td>
                        {planRows.map((plan) => {
                          const granted = grantable && (plan.current_version?.feature_codes ?? []).includes(feature.code)
                          return (
                            <td key={plan.id}>
                              {grantable ? (granted ? '✓' : '—') : t('plans.notCustomerBenefit')}
                            </td>
                          )
                        })}
                      </tr>
                    )
                  })}
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      </DataTableCard>
    </div>
  )
}
