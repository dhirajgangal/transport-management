import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { z } from 'zod'
import { createCompany } from '@/api/companies'
import { listPlans } from '@/api/saas'
import { ApiRequestError } from '@/api/errors'
import { PageHeader, FormActions } from '@/components/platform'
import { Alert, Button, Card, Field, FieldError, Select, TextField } from '@/components/ui'
import { PlanPicker } from '@/features/companies/PlanPicker'

const schema = z.object({
  company_name: z.string().trim().min(1, 'Required').max(160),
  legal_name: z.string().max(160).optional(),
  company_code: z.string().trim().min(1, 'Required').max(64),
  locale: z.enum(['en', 'hi', 'gu']),
  contact_email: z.union([z.literal(''), z.string().trim().email('Enter a valid email')]),
  contact_mobile: z.string().max(20).optional(),
  owner_name: z.string().trim().min(1, 'Required').max(120),
  owner_email: z.string().trim().email('Enter a valid email'),
  owner_mobile: z.string().trim().min(1, 'Required').max(20),
  password: z.string().min(8, 'Use at least 8 characters'),
  timezone: z.string().optional(),
  plan_id: z.string().optional(),
  billing_interval: z.enum(['monthly', 'yearly']),
  start_mode: z.enum(['none', 'trial', 'paid']),
}).superRefine((values, ctx) => {
  if (values.start_mode !== 'none' && !values.plan_id) {
    ctx.addIssue({ code: 'custom', path: ['plan_id'], message: 'Choose a plan.' })
  }
})

type FormValues = z.infer<typeof schema>

export function CompanyCreatePage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const canManage = useCanManagePlatform()
  const queryClient = useQueryClient()
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      company_name: '',
      legal_name: '',
      company_code: '',
      locale: 'en',
      contact_email: '',
      contact_mobile: '',
      owner_name: '',
      owner_email: '',
      owner_mobile: '',
      password: '',
      timezone: 'Asia/Kolkata',
      plan_id: '',
      billing_interval: 'monthly',
      start_mode: 'none',
    },
  })
  const startMode = form.watch('start_mode')
  const mutation = useMutation({
    mutationFn: (values: FormValues) => createCompany({
      company_name: values.company_name,
      company_code: values.company_code,
      legal_name: values.legal_name?.trim() || null,
      locale: values.locale,
      contact_email: values.contact_email.trim() || null,
      contact_mobile: values.contact_mobile?.trim() || null,
      owner_name: values.owner_name,
      owner_email: values.owner_email,
      owner_mobile: values.owner_mobile,
      password: values.password,
      timezone: values.timezone === '' ? undefined : values.timezone,
      ...(values.start_mode === 'none' || !values.plan_id
        ? {}
        : {
            plan_id: Number(values.plan_id),
            start_mode: values.start_mode,
            ...(values.start_mode === 'paid' ? { billing_interval: values.billing_interval } : {}),
          }),
    }),
    onSuccess: async (company) => {
      await queryClient.invalidateQueries({ queryKey: ['companies'] })
      await navigate(`/companies/${company.id}`)
    },
  })
  const error = mutation.error instanceof ApiRequestError ? mutation.error : null

  return (
    <form className="space-y-3" onSubmit={form.handleSubmit((values) => { if (canManage) mutation.mutate(values) })} noValidate>
      <PageHeader
        title={t('companies.createTitle')}
        description={t('companies.createHelp')}
      />
      <ReadOnlyNotice />
      <div className="grid items-start gap-3 lg:grid-cols-2">
        <Card title={t('companies.identity')}>
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('companies.name')} required error={form.formState.errors.company_name?.message ?? error?.fieldErrors.company_name?.[0]}>
              <TextField required {...form.register('company_name')} />
            </Field>
            <Field label={t('companies.legalName')} error={error?.fieldErrors.legal_name?.[0]}>
              <TextField {...form.register('legal_name')} />
            </Field>
            <Field label={t('companies.code')} required error={form.formState.errors.company_code?.message ?? error?.fieldErrors.company_code?.[0]}>
              <TextField required {...form.register('company_code')} />
            </Field>
            <Field label={t('companies.locale')}>
              <Select {...form.register('locale')}>
                <option value="en">English</option>
                <option value="hi">हिन्दी</option>
                <option value="gu">ગુજરાતી</option>
              </Select>
            </Field>
            <Field label={t('companies.timezone')} error={error?.fieldErrors.timezone?.[0]}>
              <TextField {...form.register('timezone')} />
            </Field>
            <Field label={t('companies.contactEmail')} error={form.formState.errors.contact_email?.message ?? error?.fieldErrors.contact_email?.[0]}>
              <TextField type="email" {...form.register('contact_email')} />
            </Field>
            <Field label={t('companies.contactMobile')} error={error?.fieldErrors.contact_mobile?.[0]}>
              <TextField {...form.register('contact_mobile')} />
            </Field>
          </div>
        </Card>
        <Card title={t('companies.ownerSection')} note={t('companies.ownerHelp')}>
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('companies.ownerName')} required error={form.formState.errors.owner_name?.message ?? error?.fieldErrors.owner_name?.[0]}>
              <TextField required {...form.register('owner_name')} />
            </Field>
            <Field label={t('companies.ownerEmail')} required error={form.formState.errors.owner_email?.message ?? error?.fieldErrors.owner_email?.[0]}>
              <TextField type="email" required {...form.register('owner_email')} />
            </Field>
            <Field label={t('companies.ownerMobile')} required error={form.formState.errors.owner_mobile?.message ?? error?.fieldErrors.owner_mobile?.[0]}>
              <TextField required {...form.register('owner_mobile')} />
            </Field>
            <Field label={t('companies.password')} required error={form.formState.errors.password?.message ?? error?.fieldErrors.password?.[0]}>
              <TextField type="password" autoComplete="new-password" required {...form.register('password')} />
            </Field>
            <Field label={t('companies.startMode')} className="sm:col-span-2">
              <Select {...form.register('start_mode')}>
                <option value="none">{t('companies.startNone')}</option>
                <option value="trial">{t('companies.startTrial')}</option>
                <option value="paid">{t('companies.startPaid')}</option>
              </Select>
            </Field>
            {startMode !== 'none' ? (
              <div className="sm:col-span-2">
                <span className="mb-1.5 block text-xs font-semibold">{t('companies.planColumn')}<span aria-hidden="true" className="required-mark" /></span>
                <PlanPicker
                  plans={plans.data?.data.plans ?? []}
                  value={form.watch('plan_id') ?? ''}
                  onChange={(planId) => form.setValue('plan_id', planId)}
                  disabled={!canManage}
                />
                <FieldError>{form.formState.errors.plan_id?.message ?? error?.fieldErrors.plan_id?.[0]}</FieldError>
              </div>
            ) : null}
            {startMode === 'paid' ? (
              <Field label={t('companies.billingCycle')} className="sm:col-span-2">
                <Select {...form.register('billing_interval')}>
                  <option value="monthly">{t('companies.monthly')}</option>
                  <option value="yearly">{t('companies.yearly')}</option>
                </Select>
              </Field>
            ) : null}
          </div>
        </Card>
      </div>
      {error && Object.keys(error.fieldErrors).length === 0 ? <Alert tone="bad">{error.message}</Alert> : null}
      <FormActions>
        <Button tone="ghost" asChild><Link to="/companies">{t('common.cancel')}</Link></Button>
        <Button type="submit" loading={mutation.isPending} disabled={!canManage}>{mutation.isPending ? t('companies.saving') : t('companies.createAction')}</Button>
      </FormActions>
    </form>
  )
}
