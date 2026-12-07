import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { platformSettings, savePlatformSettings, type PlatformSettings } from '@/api/platform'
import { PageHeader } from '@/components/platform'
import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { Alert, Badge, Button, Card, DescriptionList, DescriptionRow, ErrorState, Field, LoadingState, TextField } from '@/components/ui'

export function SettingsPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const canManage = useCanManagePlatform()
  const [notice, setNotice] = useState('')
  const settings = useQuery({ queryKey: ['platform-settings'], queryFn: ({ signal }) => platformSettings(signal) })
  const save = useMutation({
    mutationFn: savePlatformSettings,
    onSuccess: async () => {
      setNotice(t('platformSettings.saved'))
      await queryClient.invalidateQueries({ queryKey: ['platform-settings'] })
    },
  })
  const current = settings.data?.data.settings

  return (
    <div>
      <PageHeader title={t('platformSettings.title')} description={t('platformSettings.lead')} />
      <ReadOnlyNotice />
      {settings.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {settings.isError ? <ErrorState message={settings.error instanceof ApiRequestError ? settings.error.message : t('common.error')} onRetry={() => void settings.refetch()} retryLabel={t('common.retry')} /> : null}
      {notice ? <Alert tone="ok" className="mb-3">{notice}</Alert> : null}
      {save.isError ? <Alert tone="bad" className="mb-3">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</Alert> : null}
      {current ? (
        <form
          key={`${current.default_currency}-${current.default_timezone}-${current.reminder_days.join(',')}`}
          className="grid items-start gap-3 xl:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault()
            if (!canManage) return
            const form = new FormData(event.currentTarget)
            const reminder_days = String(form.get('reminder_days') ?? '').split(',').map((part) => Number(part.trim())).filter((day) => day > 0)
            void save.mutate({
              default_currency: 'INR',
              default_timezone: String(form.get('default_timezone') ?? ''),
              reminder_days,
              live_gateway_enabled: false,
              proration_enabled: false,
              grace_period_enabled: false,
              repeat_trial_allowed: false,
              automatic_renewal_charges_enabled: false,
            })
          }}
        >
          <Card title={t('platformSettings.platform')}>
            <div className="grid items-start gap-3 sm:grid-cols-2">
              <Field label={t('platformSettings.currency')}><TextField value="INR" readOnly /></Field>
              <Field label={t('platformSettings.timezone')} required><TextField name="default_timezone" defaultValue={current.default_timezone} required disabled={!canManage} /></Field>
              <Field label={t('platformSettings.reminders')} required help={t('platformSettings.remindersHint')} className="sm:col-span-2">
                <TextField name="reminder_days" defaultValue={current.reminder_days.join(', ')} required disabled={!canManage} />
              </Field>
            </div>
          </Card>
          <Card title={t('platformSettings.policies')}>
            <DescriptionList>
              {(['gateway', 'proration', 'renewal', 'grace', 'repeatTrial'] as const).map((key) => (
                <DescriptionRow key={key} label={t(`platformSettings.${key}`)}><Badge>{t('platformSettings.off')}</Badge></DescriptionRow>
              ))}
            </DescriptionList>
          </Card>
          <div className="flex justify-end gap-2 xl:col-span-2">
            <Button type="button" tone="ghost" onClick={() => void settings.refetch()}>{t('common.cancel')}</Button>
            <Button type="submit" loading={save.isPending} disabled={!canManage}>{t('common.save')}</Button>
          </div>
        </form>
      ) : null}
    </div>
  )
}

export type { PlatformSettings }
