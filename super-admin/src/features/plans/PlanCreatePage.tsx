import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createPlan, listFeatures } from '@/api/saas'
import { Button, Card, FieldError, TextField } from '@/components/ui'
import { PlatformPageHeader } from '@/components/platform'
import { emptyVersionDraft, invalidPlanNumbers, moneyError, versionPayload, type VersionDraft } from '@/features/plans/entitlements'
import { PlanEditor, type PlanTab } from '@/features/plans/PlanEditor'
import { PlanPreview } from '@/features/plans/PlanPreview'
import { VersionForm } from '@/features/plans/VersionForm'

export function PlanCreatePage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const canManage = useCanManagePlatform()
  const queryClient = useQueryClient()
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const [name, setName] = useState('')
  const [code, setCode] = useState('')
  const [description, setDescription] = useState('')
  const [draft, setDraft] = useState<VersionDraft>(emptyVersionDraft)
  const [tab, setTab] = useState<PlanTab>('overview')
  const [localError, setLocalError] = useState<string | null>(null)
  const [errorTab, setErrorTab] = useState<PlanTab>('overview')
  const mutation = useMutation({
    mutationFn: () =>
      createPlan({
        code: code.trim(),
        name: name.trim(),
        description: description.trim() || null,
        version: versionPayload(draft),
      }),
    onSuccess: async (body) => {
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
      await navigate(`/plans/${body.data.plan.id}`)
    },
  })

  const apiError = mutation.error instanceof ApiRequestError ? mutation.error : null

  function onSubmit(event: FormEvent) {
    event.preventDefault()
    if (!name.trim() || !code.trim()) {
      setLocalError(t('plans.required'))
      setErrorTab('overview')
      setTab('overview')
      return
    }
    if (invalidPlanNumbers(draft)) {
      setLocalError(t('plans.invalidLimit'))
      setErrorTab('pricing')
      setTab('pricing')
      return
    }
    if (moneyError(draft.price_monthly) || moneyError(draft.price_yearly) || (draft.currency.trim() && !/^[A-Za-z]{3}$/.test(draft.currency.trim()))) {
      setLocalError(t('plans.decimalInvalid'))
      setErrorTab('pricing')
      setTab('pricing')
      return
    }
    setLocalError(null)
    if (!canManage) return
    mutation.mutate()
  }

  const notices = [
    ...(localError ? [{ tab: errorTab, message: localError }] : []),
    ...(apiError?.fieldErrors.name?.[0] ? [{ tab: 'overview' as const, message: apiError.fieldErrors.name[0] }] : []),
    ...(apiError?.fieldErrors.code?.[0] ? [{ tab: 'overview' as const, message: apiError.fieldErrors.code[0] }] : []),
    ...(apiError && Object.keys(apiError.fieldErrors).length === 0 ? [{ tab: 'overview' as const, message: apiError.message }] : []),
  ]

  return (
    <form onSubmit={onSubmit}>
      <PlatformPageHeader eyebrow={t('plans.eyebrow')} title={t('plans.createTitle')} actions={<Button tone="ghost" asChild><Link to="/plans">{t('common.back')}</Link></Button>} />
      <ReadOnlyNotice />
      <PlanEditor
        tab={tab}
        onTab={setTab}
        notices={notices}
        disabledTabs={['history']}
        actions={(
          <Button type="submit" data-testid="save-plan" disabled={mutation.isPending || !canManage}>
            {mutation.isPending ? t('common.loading') : t('common.save')}
          </Button>
        )}
      >
      {tab === 'overview' ? (
      <Card title={t('plans.basics')}>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="text-sm">
            {t('plans.name')}
            <TextField aria-label={t('plans.name')} value={name} onChange={(event) => setName(event.target.value)} />
            <FieldError>{apiError?.fieldErrors.name?.[0]}</FieldError>
          </label>
          <label className="text-sm">
            {t('plans.code')}
            <TextField aria-label={t('plans.code')} value={code} onChange={(event) => setCode(event.target.value)} />
            <FieldError>{apiError?.fieldErrors.code?.[0]}</FieldError>
          </label>
          <label className="text-sm sm:col-span-2">
            {t('plans.description')}
            <TextField aria-label={t('plans.description')} value={description} onChange={(event) => setDescription(event.target.value)} />
          </label>
        </div>
      </Card>
      ) : null}
        {tab === 'pricing' && features.data ? (
          <VersionForm idPrefix="create" section="pricing" draft={draft} features={features.data.data.features} onChange={setDraft} />
        ) : null}
        {tab === 'features' && features.data ? (
          <VersionForm idPrefix="create" section="features" draft={draft} features={features.data.data.features} onChange={setDraft} />
        ) : null}
        {tab === 'preview' ? (
          <PlanPreview
            name={name}
            code={code}
            draft={draft}
            features={features.data?.data.features ?? []}
          />
        ) : null}
        {(tab === 'pricing' || tab === 'features') && !features.data ? <p>{t('common.loading')}</p> : null}
      </PlanEditor>
    </form>
  )
}
