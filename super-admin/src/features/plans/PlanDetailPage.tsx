import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createPlanVersion, listFeatures, listPlans, updatePlan } from '@/api/saas'
import { DecimalValue } from '@/components/DecimalValue'
import { PlatformPageHeader } from '@/components/platform'
import { PlanPreview } from '@/features/plans/PlanPreview'
import { Badge, Button, Card, ConfirmDialog, ErrorState, Skeleton, TextField } from '@/components/ui'
import { draftFromVersion, emptyVersionDraft, invalidPlanNumbers, moneyError, versionPayload, type VersionDraft } from '@/features/plans/entitlements'
import { PlanEditor, type PlanTab } from '@/features/plans/PlanEditor'
import { VersionForm } from '@/features/plans/VersionForm'
import { formatKolkata } from '@/lib/datetime'

export function PlanDetailPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const canManage = useCanManagePlatform()
  const planId = Number(params.planId)
  const queryClient = useQueryClient()
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const plan = plans.data?.data.plans.find((row) => row.id === planId)
  const [name, setName] = useState<string | null>(null)
  const [description, setDescription] = useState<string | null>(null)
  const [draft, setDraft] = useState<VersionDraft>(emptyVersionDraft)
  const [tab, setTab] = useState<PlanTab>('overview')
  const seededVersion = useRef<number | null>(null)
  const [confirm, setConfirm] = useState<'archive' | 'activate' | 'version' | null>(null)
  const [localError, setLocalError] = useState<string | null>(null)

  useEffect(() => {
    const version = plan?.current_version
    if (!version || seededVersion.current === version.id) return
    seededVersion.current = version.id
    setDraft(draftFromVersion(version))
  }, [plan])

  const shownName = name ?? plan?.name ?? ''
  const shownDescription = description ?? plan?.description ?? ''
  const versions = useMemo(
    () => [...(plan?.versions ?? [])].sort((a, b) => b.version_number - a.version_number),
    [plan?.versions],
  )

  const saveMeta = useMutation({
    mutationFn: () => updatePlan(planId, { name: shownName.trim(), description: shownDescription.trim() || null }),
    onSuccess: async () => {
      setName(null)
      setDescription(null)
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
    },
  })
  const setStatus = useMutation({
    mutationFn: (status: 'active' | 'archived') => updatePlan(planId, { status }),
    onSuccess: async () => {
      setConfirm(null)
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
    },
  })
  const submittingVersion = useRef(false)
  const addVersion = useMutation({
    onSettled: () => { submittingVersion.current = false },
    mutationFn: () => createPlanVersion(planId, versionPayload(draft)),
    onSuccess: async () => {
      setConfirm(null)
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
    },
  })

  if (plans.isLoading) return <Skeleton className="h-40" />
  if (plans.isError) {
    return (
      <ErrorState
        message={plans.error instanceof ApiRequestError ? plans.error.message : t('common.error')}
        onRetry={() => void plans.refetch()}
        retryLabel={t('common.retry')}
      />
    )
  }
  if (!plan) return <ErrorState message={t('plans.missing')} onRetry={() => void plans.refetch()} retryLabel={t('common.retry')} />

  const apiError = [saveMeta.error, setStatus.error, addVersion.error].find((error) => error instanceof ApiRequestError)

  function requestVersion() {
    if (invalidPlanNumbers(draft)) {
      setLocalError(t('plans.invalidLimit'))
      setTab('pricing')
      return
    }
    if (moneyError(draft.price_monthly) || moneyError(draft.price_yearly)) {
      setLocalError(t('plans.decimalInvalid'))
      setTab('pricing')
      return
    }
    setLocalError(null)
    setConfirm('version')
  }

  const notices = [
    ...(localError ? [{ tab: 'pricing' as const, message: localError }] : []),
    ...(apiError ? [{ tab: 'overview' as const, message: apiError.message }] : []),
  ]

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('plans.eyebrow')}
        title={plan.name}
        subtitle={plan.code}
        actions={(
          <>
            <Button tone="ghost" asChild>
              <Link to="/plans">{t('common.back')}</Link>
            </Button>
            {plan.status === 'active' ? (
              <Button type="button" tone="danger" data-testid="archive-plan" disabled={!canManage} onClick={() => setConfirm('archive')}>
                {t('plans.archive')}
              </Button>
            ) : (
              <Button type="button" data-testid="activate-plan" disabled={!canManage} onClick={() => setConfirm('activate')}>
                {t('plans.activate')}
              </Button>
            )}
          </>
        )}
      />
      <ReadOnlyNotice />
      <PlanEditor
        tab={tab}
        onTab={setTab}
        notices={notices}
        actions={(
          <>
            <Button type="button" disabled={saveMeta.isPending || !canManage} onClick={() => saveMeta.mutate()}>
              {t('plans.saveDetails')}
            </Button>
            <Button type="button" data-testid="save-version" disabled={addVersion.isPending || !canManage} onClick={requestVersion}>
              {t('plans.saveVersion')}
            </Button>
          </>
        )}
      >
        {tab === 'overview' ? (
          <Card title={t('plans.basics')}>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm">
                {t('plans.name')}
                <TextField aria-label={t('plans.name')} value={shownName} onChange={(event) => setName(event.target.value)} />
              </label>
              <label className="text-sm">
                {t('plans.description')}
                <TextField aria-label={t('plans.description')} value={shownDescription} onChange={(event) => setDescription(event.target.value)} />
              </label>
            </div>
          </Card>
        ) : null}
        {tab === 'pricing' && features.data ? (
          <VersionForm idPrefix="next" section="pricing" draft={draft} features={features.data.data.features} onChange={setDraft} />
        ) : null}
        {tab === 'features' && features.data ? (
          <VersionForm idPrefix="next" section="features" draft={draft} features={features.data.data.features} onChange={setDraft} />
        ) : null}
        {tab === 'history' ? (
          <Card title={t('plans.history')}>
            <p className="mb-3 text-sm text-[var(--muted)]">{t('plans.historyNote')}</p>
            <div className="overflow-x-auto" data-testid="version-history">
              <table className="w-full min-w-[36rem] text-left text-sm">
                <thead>
                  <tr>
                    <th className="p-2">{t('plans.version')}</th>
                    <th className="p-2">{t('plans.monthly')}</th>
                    <th className="p-2">{t('plans.yearly')}</th>
                    <th className="p-2">{t('plans.effective')}</th>
                    <th className="p-2">{t('plans.status')}</th>
                  </tr>
                </thead>
                <tbody>
                  {versions.map((version) => (
                    <tr key={version.id} className="border-t border-[var(--line)]">
                      <td className="p-2">{version.version_number}</td>
                      <td className="p-2"><DecimalValue value={version.price_monthly} currency={version.currency} /></td>
                      <td className="p-2"><DecimalValue value={version.price_yearly} currency={version.currency} /></td>
                      <td className="p-2">{formatKolkata(version.effective_from, i18n.language) ?? t('common.unknown')}</td>
                      <td className="p-2">
                        <Badge tone={version.is_current ? 'ok' : 'neutral'}>
                          {version.is_current ? t('plans.current') : t('plans.historical')}
                        </Badge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {versions.length === 0 ? <p className="text-sm">{t('plans.noVersion')}</p> : null}
          </Card>
        ) : null}
        {tab === 'preview' ? (
          <PlanPreview
            name={shownName}
            code={plan.code}
            draft={draft}
            features={features.data?.data.features ?? []}
          />
        ) : null}
      </PlanEditor>
      <ConfirmDialog
        open={confirm !== null}
        pending={addVersion.isPending}
        title={confirm === 'version' ? t('plans.confirmVersionTitle') : t('plans.confirmStatusTitle')}
        body={confirm === 'version' ? t('plans.confirmVersionBody') : t('plans.confirmStatusBody')}
        confirmLabel={t('common.confirm')}
        cancelLabel={t('common.cancel')}
        onClose={() => { if (!submittingVersion.current) setConfirm(null) }}
        onConfirm={() => {
          if (!canManage) return
          if (confirm === 'version') {
            if (submittingVersion.current) return
            submittingVersion.current = true
            addVersion.mutate()
          }
          if (confirm === 'archive') setStatus.mutate('archived')
          if (confirm === 'activate') setStatus.mutate('active')
        }}
      />
    </div>
  )
}

