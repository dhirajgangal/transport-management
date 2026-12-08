import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listMembers } from '@/api/members'
import { textLink } from '@/components/platform'
import { Card, ErrorState, LoadingState, StatusBadge } from '@/components/ui'
import { useCanManagePlatform } from '@/features/auth/permissions'
import { useErrorText } from '@/features/users/shared'

/** The company's mobile users and the state of their sign-in. Super admins only; the server decides. */
export function MembersCard({ companyId }: { companyId: number }) {
  const { t } = useTranslation()
  const errorText = useErrorText()
  const canManage = useCanManagePlatform()
  const members = useQuery({
    queryKey: ['company-members', companyId],
    queryFn: async ({ signal }) => (await listMembers(companyId, signal)).data.members,
    enabled: canManage,
  })
  if (!canManage) return null
  return (
    <Card title={t('memberAccess.listTitle')} note={t('memberAccess.listNote')}>
      {members.isLoading ? <LoadingState rows={2} label={t('common.loading')} className="p-0" /> : null}
      {members.isError ? <ErrorState message={errorText(members.error)} onRetry={() => void members.refetch()} retryLabel={t('common.retry')} /> : null}
      {members.data ? (
        <div className="overflow-x-auto">
          <table className="data-table" data-testid="company-members">
            <thead><tr>
              <th>{t('memberAccess.name')}</th><th>{t('memberAccess.mobile')}</th><th>{t('memberAccess.role')}</th><th>{t('memberAccess.pin')}</th><th>{t('memberAccess.login')}</th><th className="actions"><span className="sr-only">{t('memberAccess.manage')}</span></th>
            </tr></thead>
            <tbody>
              {members.data.map((member) => (
                <tr key={member.membership_id}>
                  <td className="font-semibold">{member.name}</td>
                  <td className="tabular-nums">{member.mobile ?? t('common.unknown')}</td>
                  <td>{t(`memberAccess.roles.${member.role}`, { defaultValue: member.role })}</td>
                  <td>
                    <StatusBadge tone={member.temporary_pin_expires_at ? 'warn' : member.pin_configured ? 'ok' : 'neutral'}>
                      {t(member.temporary_pin_expires_at ? 'memberAccess.pinTemporary' : member.pin_configured ? 'memberAccess.pinSet' : 'memberAccess.pinNotSet')}
                    </StatusBadge>
                  </td>
                  <td><StatusBadge tone={member.login_enabled && member.membership_status === 'active' ? 'ok' : 'bad'}>{t(member.membership_status !== 'active' ? 'memberAccess.inactive' : member.login_enabled ? 'memberAccess.enabled' : 'memberAccess.disabled')}</StatusBadge></td>
                  <td className="actions"><Link className={textLink} to={`/companies/${companyId}/members/${member.membership_id}`} aria-label={t('memberAccess.manageFor', { name: member.name })}>{t('memberAccess.manage')}</Link></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
    </Card>
  )
}
