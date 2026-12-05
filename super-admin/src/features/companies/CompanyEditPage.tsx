import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { showCompany, updateCompany } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { FormSection, PlatformPageHeader } from '@/components/platform'
import { Button, ErrorState, Skeleton, TextField } from '@/components/ui'
import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'

export function CompanyEditPage() {
  const { t } = useTranslation()
  const params = useParams()
  const id = Number(params.companyId)
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const canManage = useCanManagePlatform()
  const query = useQuery({
    queryKey: ['company', id],
    queryFn: ({ signal }) => showCompany(id, signal),
    enabled: Number.isInteger(id) && id > 0,
  })
  const save = useMutation({
    mutationFn: (input: Parameters<typeof updateCompany>[1]) => updateCompany(id, input),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['company', id] })
      await queryClient.invalidateQueries({ queryKey: ['companies'] })
      await navigate(`/companies/${id}`, { state: { saved: true } })
    },
  })
  const company = query.data

  if (!Number.isInteger(id) || id <= 0) return <ErrorState message={t('errors.notFound')} retryLabel={t('common.retry')} />
  if (query.isLoading) return <Skeleton className="h-40" />
  if (query.isError || !company) {
    return (
      <ErrorState
        message={query.error instanceof ApiRequestError ? query.error.message : t('common.error')}
        onRetry={() => void query.refetch()}
        retryLabel={t('common.retry')}
      />
    )
  }

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('companies.eyebrow')}
        title={t('companies.settingsTitle')}
        designGu={t('companies.editSubtitle')}
        description={t('companies.settingsHelp')}
      />
      <ReadOnlyNotice />
      <form className="space-y-4" onSubmit={(event) => {
          event.preventDefault()
          if (!canManage) return
          const data = new FormData(event.currentTarget)
          save.mutate({
            name: String(data.get('name') ?? ''),
            legal_name: String(data.get('legal_name') ?? ''),
            locale: String(data.get('locale') ?? 'en') as 'en' | 'hi' | 'gu',
            timezone: String(data.get('timezone') ?? ''),
            city: String(data.get('city') ?? ''),
            address: String(data.get('address') ?? ''),
            contact_name: String(data.get('contact_name') ?? ''),
            contact_email: String(data.get('contact_email') ?? ''),
            contact_mobile: String(data.get('contact_mobile') ?? ''),
          })
        }}>
        <div className="grid items-start gap-4 lg:grid-cols-2">
          <FormSection title={t('companies.identity')}>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-[13px]">{t('companies.name')}<TextField className="mt-1" name="name" defaultValue={company.name} required disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.legalName')}<TextField className="mt-1" name="legal_name" defaultValue={company.legal_name ?? ''} disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.contactEmail')}<TextField className="mt-1" name="contact_email" type="email" defaultValue={company.contact_email ?? ''} disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.timezone')}<TextField className="mt-1" name="timezone" defaultValue={company.timezone} required disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.locale')}
                <select className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 text-[13px]" name="locale" defaultValue={company.locale ?? 'en'} disabled={!canManage}>
                  <option value="en">English</option>
                  <option value="hi">हिन्दी</option>
                  <option value="gu">ગુજરાતી</option>
                </select>
              </label>
              <label className="text-[13px]">{t('companies.code')}<TextField className="mt-1" defaultValue={company.code} readOnly /><span className="mt-1 block text-[12px] text-[var(--muted)]">{t('companies.codeReadOnly')}</span></label>
              <label className="text-[13px]">{t('companies.contact')}<TextField className="mt-1" name="contact_name" defaultValue={company.contact_name ?? ''} disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.contactMobile')}<TextField className="mt-1" name="contact_mobile" defaultValue={company.contact_mobile ?? ''} disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.city')}<TextField className="mt-1" name="city" defaultValue={company.city ?? ''} disabled={!canManage} /></label>
              <label className="text-[13px]">{t('companies.address')}<TextField className="mt-1" name="address" defaultValue={company.address ?? ''} disabled={!canManage} /></label>
            </div>
          </FormSection>
          <FormSection title={t('companies.lifecycle')}>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-[13px]">{t('companies.status')}<TextField className="mt-1" defaultValue={t(`status.${company.status}`)} readOnly /></label>
              <label className="text-[13px]">{t('companies.plan')}<TextField className="mt-1" defaultValue={t('companies.planManaged')} readOnly /></label>
            </div>
          </FormSection>
        </div>
        {save.isError ? <p role="alert" className="text-[13px] text-danger">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</p> : null}
        <div className="flex justify-end gap-2">
          <Button tone="ghost" asChild><Link to={`/companies/${company.id}`}>{t('common.cancel')}</Link></Button>
          <Button type="submit" disabled={!canManage || save.isPending}>{save.isPending ? t('companies.saving') : t('companies.saveChanges')}</Button>
        </div>
      </form>
    </div>
  )
}
