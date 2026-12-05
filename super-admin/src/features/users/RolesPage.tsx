import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { listRoles, type CapabilityAccess } from '@/api/platformUsers'
import { DataTableCard, PlatformPageHeader } from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'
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
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('team.eyebrow')}
        title={t('security.rolesTitle')}
        designGu={t('security.rolesGu')}
        description={t('security.rolesHelp')}
        actions={<Button asChild tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]"><Link to="/users">{t('team.usersTitle')}</Link></Button>}
      />
      <p className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-[13px] text-[var(--muted)]">{t('security.rolesFixed')}</p>
      <DataTableCard title={t('security.rolesTitle')}>
        {roles.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {roles.isError ? <div className="p-5"><ErrorState message={errorText(roles.error)} retryLabel={t('common.retry')} onRetry={() => void roles.refetch()} /></div> : null}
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
      </DataTableCard>
    </div>
  )
}
