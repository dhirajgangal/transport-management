import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { showCompany, updateCompany } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { PageHeader, FormActions } from '@/components/platform'
import { Alert, Button, Card, ErrorState, Field, LoadingState, Select, TextField } from '@/components/ui'
import { ReadOnlyNotice, useCanManagePlatform } from '@/features/auth/permissions'
import { useCrumbName } from '@/components/shell/crumbName'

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
  useCrumbName(company?.name)

  if (!Number.isInteger(id) || id <= 0) return <ErrorState message={t('errors.notFound')} retryLabel={t('common.retry')} />
  if (query.isLoading) return <LoadingState label={t('common.loading')} />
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
    <div className="space-y-3">
      <PageHeader
        title={t('companies.settingsTitle')}
        description={t('companies.settingsHelp')}
      />
      <ReadOnlyNotice />
      <form className="space-y-3" onSubmit={(event) => {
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
        <div className="grid items-start gap-3 lg:grid-cols-[2fr_1fr]">
          <Card title={t('companies.identity')}>
            <div className="grid items-start gap-3 sm:grid-cols-2">
              <Field label={t('companies.name')} required><TextField name="name" defaultValue={company.name} required disabled={!canManage} /></Field>
              <Field label={t('companies.legalName')}><TextField name="legal_name" defaultValue={company.legal_name ?? ''} disabled={!canManage} /></Field>
              <Field label={t('companies.contactEmail')}><TextField name="contact_email" type="email" defaultValue={company.contact_email ?? ''} disabled={!canManage} /></Field>
              <Field label={t('companies.timezone')} required><TextField name="timezone" defaultValue={company.timezone} required disabled={!canManage} /></Field>
              <Field label={t('companies.locale')}>
                <Select name="locale" defaultValue={company.locale ?? 'en'} disabled={!canManage}>
                  <option value="en">English</option>
                  <option value="hi">हिन्दी</option>
                  <option value="gu">ગુજરાતી</option>
                </Select>
              </Field>
              <Field label={t('companies.code')} help={t('companies.codeReadOnly')}><TextField defaultValue={company.code} readOnly /></Field>
              <Field label={t('companies.contact')}><TextField name="contact_name" defaultValue={company.contact_name ?? ''} disabled={!canManage} /></Field>
              <Field label={t('companies.contactMobile')}><TextField name="contact_mobile" defaultValue={company.contact_mobile ?? ''} disabled={!canManage} /></Field>
              <Field label={t('companies.city')}><TextField name="city" defaultValue={company.city ?? ''} disabled={!canManage} /></Field>
              <Field label={t('companies.address')}><TextField name="address" defaultValue={company.address ?? ''} disabled={!canManage} /></Field>
            </div>
          </Card>
          <Card title={t('companies.lifecycle')}>
            <div className="grid gap-3">
              <Field label={t('companies.status')}><TextField defaultValue={t(`status.${company.status}`)} readOnly /></Field>
              <Field label={t('companies.planColumn')}><TextField defaultValue={t('companies.planManaged')} readOnly /></Field>
            </div>
          </Card>
        </div>
        {save.isError ? <Alert tone="bad">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</Alert> : null}
        <FormActions>
          <Button tone="ghost" asChild><Link to={`/companies/${company.id}`}>{t('common.cancel')}</Link></Button>
          <Button type="submit" loading={save.isPending} disabled={!canManage}>{save.isPending ? t('companies.saving') : t('companies.saveChanges')}</Button>
        </FormActions>
      </form>
    </div>
  )
}
