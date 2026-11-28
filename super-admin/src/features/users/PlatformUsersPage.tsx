import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { changeInvitation, changeRole, listInvitations, listPlatformUsers, resetUserMfa, setPlatformUserActive, type InvitationRow, type PlatformUserRow } from '@/api/platformUsers'
import type { StepUp } from '@/api/session'
import { StepUpDialog } from '@/features/auth/StepUpDialog'
import { DataTableCard, DateRangeFilter, FilterButton, PlatformPageHeader, SearchField, StatusFilter, StatusPill, TablePagination, TableToolbar } from '@/components/platform'
import { Button, ConfirmDialog, ErrorState, Skeleton } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { DeliveryNotice, RowMenu, SuperAdminOnly, useErrorText } from '@/features/users/shared'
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
    <TablePagination page={current} pages={pages} previousLabel={t('common.previous')} nextLabel={t('common.next')} summary={t('team.total', { total })} onPrevious={() => set(current - 1)} onNext={() => set(current + 1)} />
  )

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('team.eyebrow')}
        title={t('team.usersTitle')}
        designGu={t('team.usersGu')}
        description={t('team.usersHelp')}
        actions={(
          <>
            <Button asChild><Link to="/users/invite">{t('team.invite')}</Link></Button>
            <Button asChild tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]"><Link to="/users/roles">{t('security.rolesTitle')}</Link></Button>
            <Button asChild tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]"><Link to="/users/sessions">{t('team.sessionsTitle')}</Link></Button>
            <Button type="button" tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]" disabled title={t('team.exportOff')}>{t('common.export')}</Button>
          </>
        )}
      />
      {sent ? <p role="status" className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm">{t('team.invited', { email: sent })}</p> : null}
      {failure ? <p role="alert" className="rounded-[12px] border border-danger/40 bg-[var(--surface)] px-4 py-3 text-sm">{failure}</p> : null}
      <DataTableCard
        title={t('team.usersTitle')}
        toolbar={(
          <TableToolbar>
            <SearchField label={t('team.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
            <StatusFilter label={t('team.statusFilter')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[{ value: 'all', label: t('plans.allStatuses') }, { value: 'active', label: t('team.active') }, { value: 'inactive', label: t('team.inactive') }]} />
            <StatusFilter label={t('team.role')} value={role} onChange={(value) => { setRole(value); setPage(1) }} options={[{ value: 'all', label: t('team.allRoles') }, { value: 'super_admin', label: t('roles.super_admin') }, { value: 'support', label: t('roles.support') }]} />
            <DateRangeFilter label={t('common.dateRange')} reason={t('team.filtersOff')} />
            <FilterButton label={t('common.filters')} reason={t('team.filtersOff')} />
          </TableToolbar>
        )}
        footer={usersMeta ? pager(usersMeta.current_page, usersMeta.last_page, usersMeta.total, setPage) : undefined}
      >
        {users.isLoading ? <Skeleton className="m-5 h-32" /> : null}
        {users.isError ? <div className="p-5"><ErrorState message={errorText(users.error)} retryLabel={t('common.retry')} onRetry={() => void users.refetch()} /></div> : null}
        {users.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('team.name')}</th><th>{t('team.email')}</th><th>{t('team.role')}</th><th>{t('team.mfa')}</th><th>{t('team.lastActive')}</th><th>{t('team.status')}</th><th><span className="sr-only">{t('team.actions')}</span></th>
            </tr></thead>
            <tbody>
              {users.data.data.users.map((user) => (
                <tr key={user.id} data-testid={`user-${user.id}`}>
                  <td className="font-semibold">{user.name}</td>
                  <td>{user.email}</td>
                  <td>{roleLabel(user.platform_role)}</td>
                  <td>{user.mfa_enabled ? t('team.mfaOn') : t('team.mfaOff')}</td>
                  <td>{when(user.last_seen_at ?? user.last_login_at)}</td>
                  <td><StatusPill tone={user.status === 'active' ? 'ok' : 'bad'}>{user.status === 'active' ? t('team.active') : t('team.inactive')}</StatusPill></td>
                  <td>
                    <RowMenu label={t('team.actionsFor', { name: user.name })} items={[
                      { label: t('team.viewSessions'), onSelect: () => void navigate(`/users/sessions?user=${user.id}`) },
                      user.status === 'active'
                        ? { label: t('team.deactivate'), disabled: user.id === session.data?.user.id, onSelect: () => choose({ kind: 'deactivate', user }) }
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
        {users.data && users.data.data.users.length === 0 ? <p className="px-5 py-6 text-sm text-[var(--muted)]">{t('saas.noMatches')}</p> : null}
      </DataTableCard>

      <DeliveryNotice delivery={invitations.data?.data.delivery} />
      <DataTableCard title={t('team.invitationsTitle')} note={t('team.invitationsNote')} footer={inviteMeta ? pager(inviteMeta.current_page, inviteMeta.last_page, inviteMeta.total, setInvitePage) : undefined}>
        {invitations.isLoading ? <Skeleton className="m-5 h-24" /> : null}
        {invitations.isError ? <div className="p-5"><ErrorState message={errorText(invitations.error)} retryLabel={t('common.retry')} onRetry={() => void invitations.refetch()} /></div> : null}
        {invitations.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('team.name')}</th><th>{t('team.email')}</th><th>{t('team.role')}</th><th>{t('team.expires')}</th><th>{t('team.status')}</th><th><span className="sr-only">{t('team.actions')}</span></th>
            </tr></thead>
            <tbody>
              {invitations.data.data.invitations.map((invitation) => (
                <tr key={invitation.id} data-testid={`invitation-${invitation.id}`}>
                  <td className="font-semibold">{invitation.name}</td>
                  <td>{invitation.email}</td>
                  <td>{roleLabel(invitation.platform_role)}</td>
                  <td>{when(invitation.expires_at)}</td>
                  <td><StatusPill tone={invitation.state === 'accepted' ? 'ok' : invitation.state === 'pending' ? 'warn' : 'bad'}>{t(`team.state.${invitation.state}`)}</StatusPill></td>
                  <td>
                    {invitation.state === 'pending' || invitation.state === 'expired' ? (
                      <RowMenu label={t('team.actionsFor', { name: invitation.email })} items={[
                        { label: t('team.resend'), onSelect: () => choose({ kind: 'resend', invitation }) },
                        { label: t('team.revokeInvite'), onSelect: () => choose({ kind: 'revoke', invitation }) },
                      ]} />
                    ) : null}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
        {invitations.data && invitations.data.data.invitations.length === 0 ? <p className="px-5 py-6 text-sm text-[var(--muted)]">{t('team.noInvitations')}</p> : null}
      </DataTableCard>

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
