import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listRoles, type CapabilityAccess } from '@/api/platformUsers'
import { DataTable, PageHeader } from '@/components/platform'
import { Alert, Button } from '@/components/ui'
import { SuperAdminOnly, useErrorText } from '@/features/users/shared'

export function RolesPage() {
  const { t } = useTranslation()
  return <SuperAdminOnly title={t('security.rolesTitle')}><Roles /></SuperAdminOnly>
}

function Roles() {
  const { t } = useTranslation()
  const errorText = useErrorText()
  const roles = useQuery({ queryKey: ['platform-roles'], queryFn: ({ signal }) => listRoles(signal) })
  const cell = (access: CapabilityAccess) => access === 'manage'
    ? <><span aria-hidden="true">✓</span><span className="sr-only">{t('security.access.manage')}</span></>
    : t(`security.access.${access}`)

  return (
    <div className="space-y-3">
      <PageHeader
        title={t('security.rolesTitle')}
        description={t('security.rolesHelp')}
        actions={<Button asChild tone="secondary"><Link to="/users">{t('team.usersTitle')}</Link></Button>}
      />
      <Alert tone="neutral">{t('security.rolesFixed')}</Alert>
      <DataTable title={t('security.rolesTitle')} loading={roles.isLoading} error={roles.isError ? errorText(roles.error) : null} onRetry={() => void roles.refetch()}>
        {roles.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('security.permission')}</th>
              {roles.data.data.roles.map((role) => <th key={role.code}>{t(`roles.${role.code}`)} <span className="font-normal">({t('security.activeCount', { count: role.active_users })})</span></th>)}
            </tr></thead>
            <tbody>
              {roles.data.data.capabilities.map((row) => (
                <tr key={row.code} data-testid={`capability-${row.code}`}>
                  <td className="font-semibold">{t(`security.capability.${row.code}`, { defaultValue: row.code })}</td>
                  {roles.data.data.roles.map((role) => <td key={role.code}>{cell(row.access[role.code])}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
      </DataTable>
    </div>
  )
}
