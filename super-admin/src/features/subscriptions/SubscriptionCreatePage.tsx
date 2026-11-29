import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { listCompanies } from '@/api/companies'
import { assignSubscription, startTrial } from '@/api/platform'
import { listPlans } from '@/api/saas'
import { PlatformPageHeader } from '@/components/platform'
import { Button, Card, TextField } from '@/components/ui'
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
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('saas.createTitle')}
        designGu={t('saas.createGu')}
        description={t('saas.createHelp')}
      />
      {error ? <p role="alert" className="mb-4 rounded-[12px] border border-danger/40 bg-[var(--surface)] px-4 py-3 text-[13px]">{error}</p> : null}
      <form
        className="grid gap-4 lg:grid-cols-2"
        onSubmit={(event) => {
          event.preventDefault()
          if (!companyId || !planId) return
          save.mutate()
        }}
      >
        <Card title={t('saas.listTitle')}>
          <div className="grid gap-3">
            <label className="block text-[12px] font-semibold">
              {t('saas.columnCompany')}
              <TextField className="mt-1" value={companyQuery} placeholder={t('saas.searchCompanies')} aria-label={t('saas.searchCompanies')} onChange={(event) => setCompanyQuery(event.target.value)} />
              <select
                className="mt-2 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px]"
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
              </select>
            </label>
            <label className="block text-[12px] font-semibold">
              {t('saas.columnPlan')}
              <div className="mt-1"><PlanPicker plans={plans.data?.data.plans ?? []} value={planId} onChange={setPlanId} /></div>
            </label>
            <label className="block text-[12px] font-semibold">
              {t('saas.startMode')}
              <select className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px]" value={mode} onChange={(event) => setMode(event.target.value as 'trial' | 'paid')}>
                <option value="trial">{t('saas.startTrial')}</option>
                <option value="paid">{t('saas.paidAssign')}</option>
              </select>
            </label>
            {mode === 'paid' ? (
              <label className="block text-[12px] font-semibold">
                {t('saas.billingCycle')}
                <select className="mt-1 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px]" value={interval} onChange={(event) => setInterval(event.target.value as 'monthly' | 'yearly')}>
                  <option value="monthly">{t('companies.monthly')}</option>
                  <option value="yearly">{t('companies.yearly')}</option>
                </select>
              </label>
            ) : null}
          </div>
        </Card>
        <Card title={t('saas.billingTitle')}>
          <dl className="divide-y divide-[var(--line)] text-[13px]">
            <div className="flex justify-between gap-3 py-2">
              <dt className="text-[var(--muted)]">{t('saas.currency')}</dt>
              <dd>{version?.currency ?? t('common.unavailable')}</dd>
            </div>
            <div className="flex justify-between gap-3 py-2">
              <dt className="text-[var(--muted)]">{t('saas.planAmount')}</dt>
              <dd>{mode === 'trial' ? t('companies.trialPrice') : shownPrice ? `${shownPrice} ${version?.currency ?? ''}` : t('common.unavailable')}</dd>
            </div>
          </dl>
          <div className="mt-4 flex justify-end gap-2">
            <Button asChild tone="ghost"><Link to="/subscriptions">{t('saas.cancel')}</Link></Button>
            <Button type="submit" disabled={save.isPending || !companyId || !planId}>{t('saas.create')}</Button>
          </div>
        </Card>
      </form>
    </div>
  )
}
