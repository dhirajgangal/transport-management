import { useQuery } from '@tanstack/react-query'
import { showCompany } from '@/api/companies'
import { useCrumbName } from '@/components/shell/crumbName'

/** Billing responses carry no company name, so the breadcrumb reads it from the company record. */
export function useCompanyCrumb(companyId: number) {
  const company = useQuery({
    queryKey: ['company', companyId],
    queryFn: ({ signal }) => showCompany(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  useCrumbName(company.data?.name)
}
