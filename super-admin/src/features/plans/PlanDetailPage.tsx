import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createPlanVersion, listFeatures, listPlans, updatePlan } from '@/api/saas'
import { PageHeader } from '@/components/platform'
import { ErrorState, LoadingState } from '@/components/ui'
import { draftFromVersion, emptyVersionDraft, versionMatches, versionPayload } from '@/features/plans/entitlements'
import { PlanForm, type PlanFormValues } from '@/features/plans/PlanForm'
import { useCrumbName } from '@/components/shell/crumbName'

export function PlanDetailPage() {
  const { t } = useTranslation()
  const params = useParams()
  const canManage = useCanManagePlatform()
  const planId = Number(params.planId)
  const queryClient = useQueryClient()
  const [saved, setSaved] = useState(false)
  const busy = useRef(false)
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const plan = plans.data?.data.plans.find((row) => row.id === planId)
  useCrumbName(plan?.name)
  const mutation = useMutation({
    onSettled: () => { busy.current = false },
    mutationFn: async (values: PlanFormValues) => {
      await updatePlan(planId, {
        name: values.name,
        description: values.description || null,
        status: values.status,
      })
      if (!versionMatches(values.draft, plan?.current_version)) {
        await createPlanVersion(planId, versionPayload(values.draft))
      }
    },
    onSuccess: async () => {
      setSaved(true)
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
    },
  })

  if (plans.isLoading || features.isLoading) return <LoadingState label={t('common.loading')} />
  if (plans.isError || features.isError || !features.data) {
    const error = plans.error ?? features.error
    return (
      <ErrorState
        message={error instanceof ApiRequestError ? error.message : t('common.error')}
        onRetry={() => { void plans.refetch(); void features.refetch() }}
        retryLabel={t('common.retry')}
      />
    )
  }
  if (!plan) return <ErrorState message={t('plans.missing')} onRetry={() => void plans.refetch()} retryLabel={t('common.retry')} />

  const apiError = mutation.error instanceof ApiRequestError ? mutation.error : null
  const version = plan.current_version
  const initial: PlanFormValues = {
    name: plan.name,
    code: plan.code,
    description: plan.description ?? '',
    status: plan.status === 'archived' ? 'archived' : 'active',
    draft: version ? draftFromVersion(version) : { ...emptyVersionDraft(), currency: 'INR' },
  }

  return (
    <div>
      <PageHeader
        title={t('plans.editorLabel')}
        subtitle={`${plan.name} · ${plan.code}`}
        description={t('plans.editorHelp')}
      />
      <ReadOnlyNotice />
      <PlanForm
        formKey={`${plan.id}:${version?.id ?? 0}:${plan.updated_at ?? ''}:${plan.status}:${plan.name}:${plan.description ?? ''}`}
        initial={initial}
        codeLocked
        features={features.data.data.features}
        pending={mutation.isPending}
        saved={saved}
        disabled={!canManage}
        apiFieldErrors={apiError?.fieldErrors}
        apiMessage={apiError?.message ?? null}
        versions={plan.versions ?? []}
        onDirty={() => setSaved(false)}
        onSave={(values) => {
          if (!canManage || busy.current) return
          busy.current = true
          mutation.mutate(values)
        }}
      />
    </div>
  )
}
