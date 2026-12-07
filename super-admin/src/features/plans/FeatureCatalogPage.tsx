import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { listFeatures, saveFeature } from '@/api/saas'
import type { SaasFeature } from '@/api/types'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { DataTableCard, PlatformPageHeader, SearchField, StatusFilter } from '@/components/platform'
import { Button, ErrorState, Skeleton, TextField } from '@/components/ui'
import { canGrantOnPlan, featureKind } from '@/features/plans/entitlements'

export function FeatureCatalogPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [editing, setEditing] = useState<SaasFeature | null>(null)
  const [notice, setNotice] = useState('')
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const save = useMutation({
    mutationFn: saveFeature,
    onSuccess: async () => {
      setNotice(t('plans.catalogSaved'))
      setEditing(null)
      await queryClient.invalidateQueries({ queryKey: ['saas-features'] })
    },
  })
  const needle = search.trim().toLowerCase()
  const rows = (features.data?.data.features ?? []).filter((feature) => {
    if (status === 'active' && !feature.is_active) return false
    if (status === 'inactive' && feature.is_active) return false
    if (!needle) return true
    return [feature.name, feature.code, feature.description, feature.module_group].some((value) => (value ?? '').toLowerCase().includes(needle))
  })

  return (
    <div className="space-y-4">
      <PlatformPageHeader eyebrow={t('plans.eyebrow')} title={t('plans.catalogTitle')} description={t('plans.catalogHelp')} />
      <div className="flex flex-wrap gap-3">
        <SearchField label={t('plans.catalogSearch')} value={search} onChange={(event) => setSearch(event.target.value)} />
        <StatusFilter
          label={t('plans.catalogStatus')}
          value={status}
          onChange={setStatus}
          options={[
            { value: 'all', label: t('plans.catalogAll') },
            { value: 'active', label: t('plans.catalogActive') },
            { value: 'inactive', label: t('plans.catalogInactive') },
          ]}
        />
      </div>
      {notice ? <p className="text-[13px] text-[#059669]">{notice}</p> : null}
      {save.isError ? <p className="text-[13px] text-[#BE123C]">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</p> : null}
      {editing ? (
        <form
          className="grid gap-3 rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4 md:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            void save.mutate({
              code: editing.code,
              name: String(form.get('name') ?? ''),
              description: String(form.get('description') ?? ''),
              module_group: String(form.get('module_group') ?? ''),
              availability: editing.availability,
              is_active: form.get('is_active') === 'on',
              sort_order: Number(form.get('sort_order') ?? editing.sort_order ?? 0),
            })
          }}
        >
          <label className="text-[13px]">{t('plans.code')}<TextField name="code" value={editing.code} readOnly /></label>
          <label className="text-[13px]">{t('plans.name')}<TextField name="name" defaultValue={editing.name} required /></label>
          <label className="text-[13px] md:col-span-2">{t('plans.description')}<textarea name="description" defaultValue={editing.description ?? ''} maxLength={500} className="mt-1 min-h-20 w-full rounded-[9px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2 text-[13px]" /></label>
          <label className="text-[13px]">{t('plans.category')}<TextField name="module_group" defaultValue={editing.module_group ?? ''} maxLength={64} /></label>
          <label className="text-[13px]">{t('plans.sortOrder')}<TextField name="sort_order" type="number" defaultValue={editing.sort_order ?? 0} required /></label>
          <label className="flex items-center gap-2 text-[13px]"><input name="is_active" type="checkbox" defaultChecked={editing.is_active} />{t('plans.catalogActive')}</label>
          <div className="flex justify-end gap-2">
            <Button type="button" tone="ghost" onClick={() => setEditing(null)}>{t('common.cancel')}</Button>
            <Button type="submit" disabled={save.isPending}>{t('common.save')}</Button>
          </div>
        </form>
      ) : null}
      <DataTableCard title={t('plans.catalogTitle')} note={t('plans.catalogCodes')}>
        {features.isLoading ? <Skeleton className="h-40" /> : null}
        {features.isError ? (
          <div className="p-5">
            <ErrorState message={features.error instanceof ApiRequestError ? features.error.message : t('common.error')} onRetry={() => void features.refetch()} retryLabel={t('common.retry')} />
          </div>
        ) : null}
        <table className="data-table">
          <thead>
            <tr>
              <th>{t('plans.name')}</th>
              <th>{t('plans.category')}</th>
              <th>{t('plans.sortOrder')}</th>
              <th>{t('plans.catalogStatus')}</th>
              <th><span className="sr-only">{t('common.edit')}</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((feature) => (
              <tr key={feature.code} data-testid={`catalog-${feature.code}`}>
                <td>
                  <div className="flex flex-wrap items-center gap-2 font-medium">{feature.name}<FeatureAvailability kind={featureKind(feature)} /></div>
                  {canGrantOnPlan(feature) ? null : <div className="text-[12px]">{t('plans.notCustomerBenefit')}</div>}
                  <div className="text-[12px] text-[var(--muted)]">{feature.code}</div>
                  {feature.description ? <div className="text-[12px] text-[var(--muted)]">{feature.description}</div> : null}
                </td>
                <td>{feature.module_group}</td>
                <td>{feature.sort_order}</td>
                <td>{feature.is_active ? t('plans.catalogActive') : t('plans.catalogInactive')}</td>
                <td><Button type="button" tone="ghost" onClick={() => { setEditing(feature); setNotice('') }}>{t('plans.catalogEdit')}</Button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </DataTableCard>
    </div>
  )
}
