import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createPlan, listFeatures, updatePlan } from '@/api/saas'
import { PlatformPageHeader } from '@/components/platform'
import { ErrorState, Skeleton } from '@/components/ui'
import { versionPayload } from '@/features/plans/entitlements'
import { blankPlanForm, PlanForm, type PlanFormValues } from '@/features/plans/PlanForm'

export function PlanCreatePage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const canManage = useCanManagePlatform()
  const queryClient = useQueryClient()
  const [saved, setSaved] = useState(false)
  const busy = useRef(false)
  const features = useQuery({ queryKey: ['saas-features'], queryFn: ({ signal }) => listFeatures(signal) })
  const mutation = useMutation({
    onSettled: () => { busy.current = false },
    mutationFn: async (values: PlanFormValues) => {
      const created = await createPlan({
        code: values.code,
        name: values.name,
        description: values.description || null,
        version: versionPayload(values.draft),
      })
      if (values.status === 'archived') await updatePlan(created.data.plan.id, { status: 'archived' })
      return created
    },
    onSuccess: async (body) => {
      setSaved(true)
      await queryClient.invalidateQueries({ queryKey: ['saas-plans'] })
      await navigate(`/plans/${body.data.plan.id}`)
    },
  })
  const apiError = mutation.error instanceof ApiRequestError ? mutation.error : null

  if (features.isLoading) return <Skeleton className="h-40" />
  if (features.isError || !features.data) {
    return (
      <ErrorState
        message={features.error instanceof ApiRequestError ? features.error.message : t('common.error')}
        onRetry={() => void features.refetch()}
        retryLabel={t('common.retry')}
      />
    )
  }

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('plans.eyebrow')}
        title={t('plans.editorLabel')}
        designGu="પ્લાન બનાવો"
        description={t('plans.editorHelp')}
      />
      <ReadOnlyNotice />
      <PlanForm
        formKey="new"
        initial={blankPlanForm()}
        codeLocked={false}
        features={features.data.data.features}
        pending={mutation.isPending}
        saved={saved}
        disabled={!canManage}
        apiFieldErrors={apiError?.fieldErrors}
        apiMessage={apiError?.message ?? null}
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
