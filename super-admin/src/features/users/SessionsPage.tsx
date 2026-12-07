import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { listSessions, revokeAllSessions, revokeSession, type SessionRow } from '@/api/platformUsers'
import { ConfirmDialog, RowMenu } from '@/components/overlays'
import { DataTable, PageHeader, Pagination, textLink } from '@/components/platform'
import { Alert, Button, EmptyState, StatusBadge } from '@/components/ui'
import { expireSession } from '@/features/auth/sessionBoundary'
import { deviceName } from '@/features/users/device'
import { SuperAdminOnly, useErrorText } from '@/features/users/shared'
import { formatKolkata } from '@/lib/datetime'

type Pending = { kind: 'session' | 'allSessions'; row: SessionRow }

export function SessionsPage() {
  const { t } = useTranslation()
  return <SuperAdminOnly title={t('team.sessionsTitle')}><Sessions /></SuperAdminOnly>
}

function Sessions() {
  const { t, i18n } = useTranslation()
  const errorText = useErrorText()
  const client = useQueryClient()
  const [params] = useSearchParams()
  const requested = Number(params.get('user'))
  const userId = Number.isSafeInteger(requested) && requested > 0 ? requested : undefined
  const [page, setPage] = useState(1)
  const [pending, setPending] = useState<Pending | null>(null)
  const [failure, setFailure] = useState<string | null>(null)
  const busy = useRef(false)
  const sessions = useQuery({ queryKey: ['platform-sessions', userId ?? null, page], queryFn: ({ signal }) => listSessions({ page, user_id: userId }, signal) })
  const mutation = useMutation({
    mutationFn: (action: Pending) => action.kind === 'session' ? revokeSession(action.row.user.id, action.row.id) : revokeAllSessions(action.row.user.id),
    onSuccess: (body) => {
      setFailure(null)
      // Revoking your own session ends this sign-in.
      if (body.data.signed_out) expireSession()
      else void client.invalidateQueries({ queryKey: ['platform-sessions'] })
    },
    onError: (error) => setFailure(errorText(error)),
    onSettled: () => { busy.current = false; setPending(null) },
  })
  const meta = sessions.data?.meta

  return (
    <div className="space-y-3">
      <PageHeader
        title={t('team.sessionsTitle')}
        description={t('team.sessionsHelp')}
        actions={(
          <>
            <Button asChild tone="secondary"><Link to="/users">{t('team.usersTitle')}</Link></Button>
          </>
        )}
      />
      {failure ? <Alert tone="bad">{failure}</Alert> : null}
      {userId ? <p className="text-sm text-muted">{t('team.oneUser')} <Link className={textLink} to="/users/sessions">{t('team.showAll')}</Link></p> : null}
      <DataTable
        title={t('team.sessionsTitle')}
        note={t('team.sessionsNote')}
        loading={sessions.isLoading}
        error={sessions.isError ? errorText(sessions.error) : null}
        onRetry={() => void sessions.refetch()}
        footer={meta ? <Pagination page={meta.current_page} pages={meta.last_page} summary={t('team.total', { total: meta.total })} onPrevious={() => setPage(meta.current_page - 1)} onNext={() => setPage(meta.current_page + 1)} /> : undefined}
      >
        {sessions.data ? (
          <table className="data-table">
            <thead><tr>
              <th>{t('team.user')}</th><th>{t('team.device')}</th><th>{t('team.session')}</th><th>{t('team.lastSeen')}</th><th>{t('team.mfa')}</th><th>{t('team.status')}</th><th className="actions"><span className="sr-only">{t('team.actions')}</span></th>
            </tr></thead>
            <tbody>
              {sessions.data.data.sessions.map((row) => (
                <tr key={row.id} data-testid={`session-${row.reference}`}>
                  <td className="font-semibold">{row.user.name}</td>
                  <td>{deviceName(row.user_agent) ?? t('common.unknown')}{row.ip_address ? <span className="block text-xs text-muted">{row.ip_address}</span> : null}</td>
                  <td className="tabular-nums">{row.reference}</td>
                  <td>{formatKolkata(row.last_activity_at, i18n.language) ?? t('common.unavailable')}</td>
                  <td>{row.mfa_verified ? t('team.verified') : t('team.notVerified')}</td>
                  <td><StatusBadge tone="ok">{row.current ? t('team.current') : t('team.active')}</StatusBadge></td>
                  <td className="actions">
                    <RowMenu label={t('team.actionsFor', { name: `${row.user.name} ${row.reference}` })} items={[
                      { label: t('team.revokeSession'), danger: true, onSelect: () => { setFailure(null); setPending({ kind: 'session', row }) } },
                      { label: t('team.revokeAll'), danger: true, onSelect: () => { setFailure(null); setPending({ kind: 'allSessions', row }) } },
                    ]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
        {sessions.data && sessions.data.data.sessions.length === 0 ? <EmptyState compact title={t('team.noSessions')} /> : null}
      </DataTable>
      <ConfirmDialog
        open={pending !== null}
        pending={mutation.isPending}
        danger
        title={pending ? t(`team.confirm.${pending.kind}.title`, { name: pending.row.user.name }) : ''}
        body={pending ? `${t(`team.confirm.${pending.kind}.body`, { name: pending.row.user.name })}${pending.row.current ? ` ${t('team.ownSession')}` : ''}` : ''}
        confirmLabel={t('saas.confirm')}
        cancelLabel={t('saas.cancel')}
        onClose={() => { if (!mutation.isPending) setPending(null) }}
        onConfirm={() => { if (!pending || busy.current) return; busy.current = true; mutation.mutate(pending) }}
      />
    </div>
  )
}
