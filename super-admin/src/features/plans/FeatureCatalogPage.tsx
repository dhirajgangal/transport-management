import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { listFeatures, saveFeature } from '@/api/saas'
import type { SaasFeature } from '@/api/types'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { Modal } from '@/components/overlays'
import { DataTable, FilterBar, FilterSelect, PageHeader, SearchInput } from '@/components/platform'
import { Alert, Button, Checkbox, EmptyState, Field, StatusBadge, TextArea, TextField } from '@/components/ui'
import { canGrantOnPlan, featureKind } from '@/features/plans/entitlements'
import { featureName } from '@/features/plans/featureName'
import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'

export function FeatureCatalogPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [editing, setEditing] = useState<SaasFeature | null>(null)
  const [notice, setNotice] = useState('')
  const canManage = useCanManagePlatform()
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
    return [feature.name, featureName(t, feature), feature.code, feature.description, feature.module_group].some((value) => (value ?? '').toLowerCase().includes(needle))
  })

  const saveError = save.isError ? (save.error instanceof ApiRequestError ? save.error.message : t('common.error')) : null
  const closeEditor = () => {
    setEditing(null)
    save.reset()
  }

  return (
    <div className="space-y-3">
      <PageHeader title={t('plans.catalogTitle')} description={t('plans.catalogHelp')} />
      <ReadOnlyNotice />
      {notice ? <Alert tone="ok">{notice}</Alert> : null}
      {editing ? (
        <Modal
          size="md"
          title={`${t('plans.catalogEdit')} · ${featureName(t, editing)}`}
          locked={save.isPending}
          onClose={closeEditor}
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
          footer={(
            <>
              <Button type="button" tone="secondary" disabled={save.isPending} onClick={closeEditor}>{t('common.cancel')}</Button>
              <Button type="submit" loading={save.isPending}>{t('common.save')}</Button>
            </>
          )}
        >
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('plans.code')}><TextField name="code" value={editing.code} readOnly /></Field>
            <Field label={t('plans.name')} required><TextField name="name" defaultValue={editing.name} required /></Field>
            <Field label={t('plans.description')} className="sm:col-span-2"><TextArea name="description" defaultValue={editing.description ?? ''} maxLength={500} /></Field>
            <Field label={t('plans.category')}><TextField name="module_group" defaultValue={editing.module_group ?? ''} maxLength={64} /></Field>
            <Field label={t('plans.sortOrder')} required><TextField name="sort_order" type="number" defaultValue={editing.sort_order ?? 0} required /></Field>
            <Checkbox name="is_active" defaultChecked={editing.is_active} label={t('plans.catalogActive')} />
            {saveError ? <Alert tone="bad" className="sm:col-span-2">{saveError}</Alert> : null}
          </div>
        </Modal>
      ) : null}
      <DataTable
        title={t('plans.catalogTitle')}
        note={t('plans.catalogCodes')}
        loading={features.isLoading}
        error={features.isError ? (features.error instanceof ApiRequestError ? features.error.message : t('common.error')) : null}
        onRetry={() => void features.refetch()}
        toolbar={(
          <FilterBar>
            <SearchInput label={t('plans.catalogSearch')} value={search} onChange={(event) => setSearch(event.target.value)} />
            <FilterSelect
              label={t('plans.catalogStatus')}
              value={status}
              onChange={setStatus}
              options={[
                { value: 'all', label: t('plans.catalogAll') },
                { value: 'active', label: t('plans.catalogActive') },
                { value: 'inactive', label: t('plans.catalogInactive') },
              ]}
            />
          </FilterBar>
        )}
      >
        <table className="data-table">
          <thead>
            <tr>
              <th>{t('plans.name')}</th>
              <th>{t('plans.category')}</th>
              <th className="num">{t('plans.sortOrder')}</th>
              <th>{t('plans.catalogStatus')}</th>
              <th className="actions"><span className="sr-only">{t('common.edit')}</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((feature) => (
              <tr key={feature.code} data-testid={`catalog-${feature.code}`}>
                <td>
                  <div className="flex flex-wrap items-center gap-2 font-medium">{featureName(t, feature)}<FeatureAvailability kind={featureKind(feature)} /></div>
                  {canGrantOnPlan(feature) ? null : <div className="text-xs">{t('plans.notCustomerBenefit')}</div>}
                  <div className="text-xs text-muted">{feature.code}</div>
                  {feature.description ? <div className="text-xs text-muted">{feature.description}</div> : null}
                </td>
                <td>{feature.module_group}</td>
                <td className="num">{feature.sort_order}</td>
                <td><StatusBadge tone={feature.is_active ? 'ok' : 'neutral'}>{feature.is_active ? t('plans.catalogActive') : t('plans.catalogInactive')}</StatusBadge></td>
                <td className="actions"><Button type="button" size="sm" tone="ghost" disabled={!canManage} onClick={() => { setEditing(feature); setNotice('') }}>{t('plans.catalogEdit')}</Button></td>
              </tr>
            ))}
          </tbody>
        </table>
        {features.data && rows.length === 0 ? <EmptyState compact title={t('common.empty')} /> : null}
      </DataTable>
    </div>
  )
}
