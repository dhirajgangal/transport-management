import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { platformSettings, savePlatformSettings, type PlatformSettings } from '@/api/platform'
import { PlatformPageHeader } from '@/components/platform'
import { Button, ErrorState, Skeleton, TextField } from '@/components/ui'

export function SettingsPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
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
      <PlatformPageHeader eyebrow={t('platformSettings.eyebrow')} title={t('platformSettings.title')} designGu={t('platformSettings.subtitle')} description={t('platformSettings.lead')} />
      {settings.isLoading ? <Skeleton className="h-40" /> : null}
      {settings.isError ? <ErrorState message={settings.error instanceof ApiRequestError ? settings.error.message : t('common.error')} onRetry={() => void settings.refetch()} retryLabel={t('common.retry')} /> : null}
      {notice ? <p className="mb-3 text-[13px] text-[#059669]">{notice}</p> : null}
      {save.isError ? <p className="mb-3 text-[13px] text-[#BE123C]">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</p> : null}
      {current ? (
        <form
          key={`${current.default_currency}-${current.default_timezone}-${current.reminder_days.join(',')}`}
          className="grid gap-3.5 xl:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault()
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
          <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4">
            <h2 className="mb-3 text-[16px] font-bold">{t('platformSettings.title')}</h2>
            <label className="mb-3 block text-[13px]">{t('platformSettings.currency')}<TextField value="INR" readOnly /></label>
            <label className="mb-3 block text-[13px]">{t('platformSettings.timezone')}<TextField name="default_timezone" defaultValue={current.default_timezone} required /></label>
            <label className="block text-[13px]">
              {t('platformSettings.reminders')}
              <TextField name="reminder_days" defaultValue={current.reminder_days.join(', ')} required />
              <span className="mt-1 block text-[12px] text-[var(--muted)]">{t('platformSettings.remindersHint')}</span>
            </label>
          </section>
          <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4">
            <h2 className="mb-3 text-[16px] font-bold">{t('platformSettings.policies')}</h2>
            {[
              ['gateway', current.live_gateway_enabled],
              ['proration', current.proration_enabled],
              ['renewal', current.automatic_renewal_charges_enabled],
              ['grace', current.grace_period_enabled],
              ['repeatTrial', current.repeat_trial_allowed],
            ].map(([key, enabled]) => (
              <p key={String(key)} className="flex justify-between border-b border-[var(--line)] py-2 text-[13px]">
                <span>{t(`platformSettings.${key}`)}</span>
                <span>{enabled ? t('common.confirm') : t('platformSettings.off')}</span>
              </p>
            ))}
          </section>
          <div className="flex justify-end gap-2 xl:col-span-2">
            <Button type="button" tone="ghost" onClick={() => void settings.refetch()}>{t('common.cancel')}</Button>
            <Button type="submit" disabled={save.isPending}>{t('common.save')}</Button>
          </div>
        </form>
      ) : null}
    </div>
  )
}

export type { PlatformSettings }
