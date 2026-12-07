import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listCompanies } from '@/api/companies'
import { assignSubscription, startTrial } from '@/api/platform'
import { listPlans } from '@/api/saas'
import { PageHeader } from '@/components/platform'
import { Alert, Button, Card, DescriptionList, DescriptionRow, Field, Select, TextField } from '@/components/ui'
import { PlanPicker } from '@/features/companies/PlanPicker'

export function SubscriptionCreatePage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [companyQuery, setCompanyQuery] = useState('')
  const [companyId, setCompanyId] = useState('')
  const [pickedLabel, setPickedLabel] = useState('')
  const [planId, setPlanId] = useState('')
  const [mode, setMode] = useState<'trial' | 'paid'>('paid')
  const [interval, setInterval] = useState<'monthly' | 'yearly'>('monthly')
  const [error, setError] = useState<string | null>(null)
  const companies = useQuery({
    queryKey: ['subscription-companies', companyQuery],
    queryFn: ({ signal }) => listCompanies({ page: 1, perPage: 20, search: companyQuery }, signal),
  })
  const plans = useQuery({ queryKey: ['saas-plans'], queryFn: ({ signal }) => listPlans(signal) })
  const options = useMemo(() => {
    const rows = (companies.data?.data.companies ?? []).map((company) => ({
      id: company.id,
      name: company.name,
      code: company.code,
    }))
    if (companyId && !rows.some((company) => String(company.id) === companyId)) {
      return [{ id: Number(companyId), name: pickedLabel, code: '' }, ...rows]
    }
    return rows
  }, [companies.data, companyId, pickedLabel])
  const version = plans.data?.data.plans.find((plan) => String(plan.id) === planId)?.current_version
  const price = interval === 'yearly' ? version?.price_yearly : version?.price_monthly
  const shownPrice = mode === 'trial' ? null : price
  const save = useMutation({
    mutationFn: () => {
      const company = Number(companyId)
      const plan = Number(planId)
      return mode === 'trial' ? startTrial(company, plan) : assignSubscription(company, plan, interval)
    },
    onSuccess: () => navigate(`/subscriptions/${companyId}`),
    onError: (reason) => setError(reason instanceof ApiRequestError ? reason.message : t('common.error')),
  })

  return (
    <div>
      <PageHeader
        title={t('saas.createTitle')}
        description={t('saas.createHelp')}
      />
      {error ? <Alert tone="bad" className="mb-3">{error}</Alert> : null}
      <form
        className="grid items-start gap-3 lg:grid-cols-[2fr_1fr]"
        onSubmit={(event) => {
          event.preventDefault()
          if (!companyId || !planId) return
          save.mutate()
        }}
      >
        <Card title={t('saas.listTitle')}>
          <div className="grid gap-3">
            <div>
              <span className="mb-1.5 block text-xs font-semibold">{t('saas.columnCompany')}<span aria-hidden="true" className="required-mark" /></span>
              <div className="grid gap-2">
                <TextField value={companyQuery} placeholder={t('saas.searchCompanies')} aria-label={t('saas.searchCompanies')} onChange={(event) => setCompanyQuery(event.target.value)} />
                <Select
                  value={companyId}
                  aria-label={t('saas.columnCompany')}
                  onChange={(event) => {
                    const next = event.target.value
                    const row = options.find((company) => String(company.id) === next)
                    setCompanyId(next)
                    setPickedLabel(row ? `${row.name}${row.code ? ` (${row.code})` : ''}` : '')
                  }}
                >
                  <option value="">{t('saas.noCompany')}</option>
                  {options.map((company) => (
                    <option key={company.id} value={String(company.id)}>
                      {company.name}{company.code ? ` (${company.code})` : ''}
                    </option>
                  ))}
                </Select>
              </div>
            </div>
            <div>
              <span className="mb-1.5 block text-xs font-semibold">{t('saas.columnPlan')}<span aria-hidden="true" className="required-mark" /></span>
              <PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={setPlanId} />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label={t('saas.startMode')}>
                <Select value={mode} onChange={(event) => setMode(event.target.value as 'trial' | 'paid')}>
                  <option value="trial">{t('saas.startTrial')}</option>
                  <option value="paid">{t('saas.paidAssign')}</option>
                </Select>
              </Field>
              {mode === 'paid' ? (
                <Field label={t('saas.billingCycle')}>
                  <Select value={interval} onChange={(event) => setInterval(event.target.value as 'monthly' | 'yearly')}>
                    <option value="monthly">{t('companies.monthly')}</option>
                    <option value="yearly">{t('companies.yearly')}</option>
                  </Select>
                </Field>
              ) : null}
            </div>
          </div>
        </Card>
        <Card title={t('saas.billingTitle')}>
          <DescriptionList>
            <DescriptionRow label={t('saas.currency')}>{version?.currency ?? t('common.unavailable')}</DescriptionRow>
            <DescriptionRow label={t('saas.planAmount')}>{mode === 'trial' ? t('companies.trialPrice') : shownPrice ? `${shownPrice} ${version?.currency ?? ''}` : t('common.unavailable')}</DescriptionRow>
          </DescriptionList>
          <div className="mt-4 flex justify-end gap-2">
            <Button asChild tone="ghost"><Link to="/subscriptions">{t('saas.cancel')}</Link></Button>
            <Button type="submit" loading={save.isPending} disabled={!companyId || !planId}>{t('saas.create')}</Button>
          </div>
        </Card>
      </form>
    </div>
  )
}
