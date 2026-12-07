import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { textLink } from '@/components/platform'

/**
 * The company an audit event belongs to. A null company is a platform-level event, such as a plan
 * change, and is labelled as such rather than as missing data. Only the ID is available: the audit
 * API returns no company name.
 */
export function AuditCompany({ companyId }: { companyId: number | null }) {
  const { t } = useTranslation()
  if (companyId === null) return <span className="text-muted">{t('saas.platformEvent')}</span>
  return <Link className={textLink} to={`/companies/${companyId}`}>{t('saas.companyRef', { id: companyId })}</Link>
}
