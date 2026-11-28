import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { z } from 'zod'
import { createCompany } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { FormSection, PlatformPageHeader } from '@/components/platform'
import { Button, FieldError, TextField } from '@/components/ui'

const schema = z.object({
  company_name: z.string().min(1).max(160),
  company_code: z.string().min(1).max(64),
  owner_name: z.string().min(1).max(120),
  owner_email: z.string().min(1),
  owner_mobile: z.string().min(1).max(20),
  password: z.string().min(1),
  timezone: z.string().optional(),
})

type FormValues = z.infer<typeof schema>

function LockedField({ label }: { label: string }) {
  const { t } = useTranslation()
  return (
    <label className="block text-sm">
      {label}
      <TextField className="mt-1" value="" disabled title={t('companies.unsupported')} aria-label={label} />
      <span className="text-xs text-[var(--muted)]">{t('companies.unsupported')}</span>
    </label>
  )
}

export function CompanyCreatePage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const canManage = useCanManagePlatform()
  const queryClient = useQueryClient()
  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { company_name: '', company_code: '', owner_name: '', owner_email: '', owner_mobile: '', password: '', timezone: 'Asia/Kolkata' },
  })
  const mutation = useMutation({
    mutationFn: (values: FormValues) => createCompany({ ...values, timezone: values.timezone === '' ? undefined : values.timezone }),
    onSuccess: async (company) => {
      await queryClient.invalidateQueries({ queryKey: ['companies'] })
      await navigate(`/companies/${company.id}`)
    },
  })
  const error = mutation.error instanceof ApiRequestError ? mutation.error : null

  return (
    <form className="space-y-4" onSubmit={form.handleSubmit((values) => { if (canManage) mutation.mutate(values) })} noValidate>
      <PlatformPageHeader
        eyebrow={t('companies.eyebrow')}
        title={t('companies.createTitle')}
        description={t('companies.description')}
      />
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <FormSection title={t('companies.identity')}>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block text-sm">
              {t('companies.name')}
              <TextField className="mt-1" {...form.register('company_name')} />
              <FieldError>{error?.fieldErrors.company_name?.[0]}</FieldError>
            </label>
            <LockedField label={t('companies.legalName')} />
            <label className="block text-sm">
              {t('companies.code')}
              <TextField className="mt-1" {...form.register('company_code')} />
              <FieldError>{error?.fieldErrors.company_code?.[0]}</FieldError>
            </label>
            <LockedField label={t('companies.locale')} />
            <label className="block text-sm sm:col-span-2">
              {t('companies.timezone')}
              <TextField className="mt-1" {...form.register('timezone')} />
              <FieldError>{error?.fieldErrors.timezone?.[0]}</FieldError>
            </label>
          </div>
        </FormSection>
        <FormSection title={t('companies.ownerSection')}>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block text-sm">
              {t('companies.ownerName')}
              <TextField className="mt-1" {...form.register('owner_name')} />
              <FieldError>{error?.fieldErrors.owner_name?.[0]}</FieldError>
            </label>
            <label className="block text-sm">
              {t('companies.ownerEmail')}
              <TextField className="mt-1" {...form.register('owner_email')} />
              <FieldError>{error?.fieldErrors.owner_email?.[0]}</FieldError>
            </label>
            <label className="block text-sm">
              {t('companies.ownerMobile')}
              <TextField className="mt-1" {...form.register('owner_mobile')} />
              <FieldError>{error?.fieldErrors.owner_mobile?.[0]}</FieldError>
            </label>
            <label className="block text-sm">
              {t('companies.password')}
              <TextField className="mt-1" type="password" autoComplete="new-password" {...form.register('password')} />
              <FieldError>{error?.fieldErrors.password?.[0]}</FieldError>
            </label>
            <LockedField label={t('companies.planColumn')} />
            <LockedField label={t('companies.renewal')} />
          </div>
        </FormSection>
      </div>
      {error && Object.keys(error.fieldErrors).length === 0 ? <FieldError>{error.message}</FieldError> : null}
      <ReadOnlyNotice />
      <div className="flex flex-wrap items-center justify-end gap-2">
        <Button tone="ghost" asChild><Link to="/companies">{t('common.cancel')}</Link></Button>
        <Button type="submit" disabled={mutation.isPending || !canManage}>{t('common.save')}</Button>
      </div>
    </form>
  )
}
