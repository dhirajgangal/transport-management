import { Plus } from 'lucide-react'
import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { changeInvitation, changeRole, listInvitations, listPlatformUsers, resetUserMfa, setPlatformUserActive, type InvitationRow, type PlatformUserRow } from '@/api/platformUsers'
import type { StepUp } from '@/api/session'
import { StepUpDialog } from '@/features/auth/StepUpDialog'
import { ConfirmDialog, RowMenu } from '@/components/overlays'
import { DataTable, FilterBar, FilterSelect, PageHeader, Pagination, SearchInput } from '@/components/platform'
import { Alert, Button, EmptyState, StatusBadge } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { DeliveryNotice, SuperAdminOnly, useErrorText } from '@/features/users/shared'
import { formatKolkata } from '@/lib/datetime'

type Pending =
  | { kind: 'activate' | 'deactivate' | 'makeSuper' | 'makeSupport'; user: PlatformUserRow }
  | { kind: 'resend' | 'revoke'; invitation: InvitationRow }

export function PlatformUsersPage() {
  const { t } = useTranslation()
  return <SuperAdminOnly title={t('team.usersTitle')}><Users /></SuperAdminOnly>
}

function Users() {
  const { t, i18n } = useTranslation()
  const errorText = useErrorText()
  const client = useQueryClient()
  const session = useSession()
  const location = useLocation()
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [invitePage, setInvitePage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [role, setRole] = useState('all')
  const [pending, setPending] = useState<Pending | null>(null)
  const [failure, setFailure] = useState<string | null>(null)
  const busy = useRef(false)
  const [resetting, setResetting] = useState<PlatformUserRow | null>(null)
  const reset = useMutation({
    mutationFn: (input: { userId: number; stepUp: StepUp }) => resetUserMfa(input.userId, input.stepUp),
    gcTime: 0,
    onSuccess: () => {
      setResetting(null)
      void client.invalidateQueries({ queryKey: ['platform-users'] })
    },
  })
  const filters = { page, search: search.trim() || undefined, status: status === 'all' ? undefined : status, role: role === 'all' ? undefined : role }
  const users = useQuery({ queryKey: ['platform-users', filters], queryFn: ({ signal }) => listPlatformUsers(filters, signal) })
  const invitations = useQuery({ queryKey: ['platform-invitations', invitePage], queryFn: ({ signal }) => listInvitations(invitePage, signal) })
  const sent = (location.state as { invited?: string } | null)?.invited

  const mutation = useMutation({
    mutationFn: async (action: Pending) => {
      if (action.kind === 'makeSuper' || action.kind === 'makeSupport') await changeRole(action.user.id, action.kind === 'makeSuper' ? 'super_admin' : 'support')
      else if ('user' in action) await setPlatformUserActive(action.user.id, action.kind === 'activate')
      else await changeInvitation(action.invitation.id, action.kind)
    },
    onSuccess: () => setFailure(null),
    onError: (error) => setFailure(errorText(error)),
    onSettled: () => {
      busy.current = false
      setPending(null)
      void client.invalidateQueries({ queryKey: ['platform-users'] })
      void client.invalidateQueries({ queryKey: ['platform-invitations'] })
      void client.invalidateQueries({ queryKey: ['platform-roles'] })
    },
  })
  const choose = (next: Pending) => {
    setFailure(null)
    if (sent) void navigate('.', { replace: true, state: null })
    setPending(next)
  }
  const when = (value: string | null) => formatKolkata(value, i18n.language) ?? t('team.never')
  const roleLabel = (value: string | null) => (value ? t(`roles.${value}`) : t('common.unknown'))
  const confirmName = pending ? ('user' in pending ? pending.user.name : pending.invitation.email) : ''
  const usersMeta = users.data?.meta
  const inviteMeta = invitations.data?.meta
  const pager = (current: number, pages: number, total: number, set: (page: number) => void) => (
    <Pagination page={current} pages={pages} summary={t('team.total', { total })} onPrevious={() => set(current - 1)} onNext={() => set(current + 1)} />
  )

  return (
    <div className="space-y-3">
      <PageHeader
        title={t('team.usersTitle')}
        description={t('team.usersHelp')}
        actions={(
          <>
            <Button asChild tone="secondary"><Link to="/users/roles">{t('security.rolesTitle')}</Link></Button>
            <Button asChild tone="secondary"><Link to="/users/sessions">{t('team.sessionsTitle')}</Link></Button>
            <Button asChild><Link to="/users/invite"><Plus aria-hidden="true" className="size-4" />{t('team.invite')}</Link></Button>
          </>
        )}
      />
      {sent ? <Alert tone="ok">{t('team.invited', { email: sent })}</Alert> : null}
      {failure ? <Alert tone="bad">{failure}</Alert> : null}
      <DataTable
        title={t('team.usersTitle')}
        loading={users.isLoading}
        error={users.isError ? errorText(users.error) : null}
        onRetry={() => void users.refetch()}
        toolbar={(
          <FilterBar>
            <SearchInput label={t('team.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
            <FilterSelect label={t('team.statusFilter')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[{ value: 'all', label: t('plans.allStatuses') }, { value: 'active', label: t('team.active') }, { value: 'inactive', label: t('team.inactive') }]} />
            <FilterSelect label={t('team.role')} value={role} onChange={(value) => { setRole(value); setPage(1) }} options={[{ value: 'all', label: t('team.allRoles') }, { value: 'super_admin', label: t('roles.super_admin') }, { value: 'support', label: t('roles.support') }]} />
          </FilterBar>
        )}
        footer={usersMeta ? pager(usersMeta.current_page, usersMeta.last_page, usersMeta.total, setPage) : undefined}
      >
        {users.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('team.name')}</th><th>{t('team.email')}</th><th>{t('team.role')}</th><th>{t('team.mfa')}</th><th>{t('team.lastActive')}</th><th>{t('team.status')}</th><th className="actions"><span className="sr-only">{t('team.actions')}</span></th>
            </tr></thead>
            <tbody>
              {users.data.data.users.map((user) => (
                <tr key={user.id} data-testid={`user-${user.id}`}>
                  <td className="font-semibold">{user.name}</td>
                  <td>{user.email}</td>
                  <td>{roleLabel(user.platform_role)}</td>
                  <td>{user.mfa_enabled ? t('team.mfaOn') : t('team.mfaOff')}</td>
                  <td className="nowrap">{when(user.last_seen_at ?? user.last_login_at)}</td>
                  <td><StatusBadge tone={user.status === 'active' ? 'ok' : 'bad'}>{user.status === 'active' ? t('team.active') : t('team.inactive')}</StatusBadge></td>
                  <td className="actions">
                    <RowMenu label={t('team.actionsFor', { name: user.name })} items={[
                      { label: t('team.viewSessions'), onSelect: () => void navigate(`/users/sessions?user=${user.id}`) },
                      user.status === 'active'
                        ? { label: t('team.deactivate'), danger: true, disabled: user.id === session.data?.user.id, onSelect: () => choose({ kind: 'deactivate', user }) }
                        : { label: t('team.activate'), onSelect: () => choose({ kind: 'activate', user }) },
                      user.platform_role === 'super_admin'
                        ? { label: t('security.makeSupport'), disabled: user.id === session.data?.user.id, onSelect: () => choose({ kind: 'makeSupport', user }) }
                        : { label: t('security.makeSuper'), disabled: user.id === session.data?.user.id, onSelect: () => choose({ kind: 'makeSuper', user }) },
                      { label: t('security.resetMfa'), disabled: user.id === session.data?.user.id || !user.mfa_enabled, onSelect: () => { reset.reset(); setFailure(null); setResetting(user) } },
                    ]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
        {users.data && users.data.data.users.length === 0 ? <EmptyState compact title={t('saas.noMatches')} /> : null}
      </DataTable>

      <DeliveryNotice delivery={invitations.data?.data.delivery} />
      <DataTable title={t('team.invitationsTitle')} note={t('team.invitationsNote')} loading={invitations.isLoading} error={invitations.isError ? errorText(invitations.error) : null} onRetry={() => void invitations.refetch()} footer={inviteMeta ? pager(inviteMeta.current_page, inviteMeta.last_page, inviteMeta.total, setInvitePage) : undefined}>
        {invitations.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('team.name')}</th><th>{t('team.email')}</th><th>{t('team.role')}</th><th>{t('team.expires')}</th><th>{t('team.status')}</th><th className="actions"><span className="sr-only">{t('team.actions')}</span></th>
            </tr></thead>
            <tbody>
              {invitations.data.data.invitations.map((invitation) => (
                <tr key={invitation.id} data-testid={`invitation-${invitation.id}`}>
                  <td className="font-semibold">{invitation.name}</td>
                  <td>{invitation.email}</td>
                  <td>{roleLabel(invitation.platform_role)}</td>
                  <td className="nowrap">{when(invitation.expires_at)}</td>
                  <td><StatusBadge tone={invitation.state === 'accepted' ? 'ok' : invitation.state === 'pending' ? 'warn' : 'bad'}>{t(`team.state.${invitation.state}`)}</StatusBadge></td>
                  <td className="actions">
                    {invitation.state === 'pending' || invitation.state === 'expired' ? (
                      <RowMenu label={t('team.actionsFor', { name: invitation.email })} items={[
                        { label: t('team.resend'), onSelect: () => choose({ kind: 'resend', invitation }) },
                        { label: t('team.revokeInvite'), danger: true, onSelect: () => choose({ kind: 'revoke', invitation }) },
                      ]} />
                    ) : null}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
        {invitations.data && invitations.data.data.invitations.length === 0 ? <EmptyState compact title={t('team.noInvitations')} /> : null}
      </DataTable>

      {resetting ? (
        <StepUpDialog
          title={t('security.resetTitle', { name: resetting.name })}
          body={t('security.resetBody', { name: resetting.name })}
          confirmLabel={t('security.resetMfa')}
          pending={reset.isPending}
          error={reset.isError ? errorText(reset.error) : undefined}
          onSubmit={(stepUp) => reset.mutate({ userId: resetting.id, stepUp })}
          onClose={() => setResetting(null)}
        />
      ) : null}
      <ConfirmDialog
        open={pending !== null}
        pending={mutation.isPending}
        danger={pending?.kind === 'deactivate' || pending?.kind === 'revoke'}
        title={pending ? t(`team.confirm.${pending.kind}.title`, { name: confirmName }) : ''}
        body={pending ? t(`team.confirm.${pending.kind}.body`, { name: confirmName }) : ''}
        confirmLabel={t('saas.confirm')}
        cancelLabel={t('saas.cancel')}
        onClose={() => { if (!mutation.isPending) setPending(null) }}
        onConfirm={() => { if (!pending || busy.current) return; busy.current = true; mutation.mutate(pending) }}
      />
    </div>
  )
}
