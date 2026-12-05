import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { listNotifications, markAllNotificationsRead, markNotificationRead } from '@/api/inbox'
import { DataTableCard, PlatformPageHeader, SearchField, StatusFilter, StatusPill, TablePagination } from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'
import { formatKolkata } from '@/lib/datetime'

export function NotificationsPage() {
  const { t, i18n } = useTranslation()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('all')
  const [search, setSearch] = useState('')
  const query = useQuery({
    queryKey: ['platform-notifications', page, status, search],
    queryFn: ({ signal }) => listNotifications({ page, status, q: search }, signal),
  })
  const refresh = async () => {
    await queryClient.invalidateQueries({ queryKey: ['platform-notifications'] })
    await queryClient.invalidateQueries({ queryKey: ['platform-notification-count'] })
  }
  const one = useMutation({ mutationFn: markNotificationRead, onSuccess: refresh })
  const all = useMutation({ mutationFn: markAllNotificationsRead, onSuccess: refresh })
  const rows = query.data?.data.notifications ?? []
  const total = query.data?.meta?.total ?? 0
  const pages = Math.max(1, Math.ceil(total / (query.data?.meta?.per_page || 20)))

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('notifications.eyebrow')}
        title={t('notifications.title')}
        designGu={t('notifications.subtitle')}
        description={t('notifications.lead')}
        actions={<Button type="button" disabled={all.isPending || (query.data?.meta?.unread_count ?? 0) === 0} onClick={() => void all.mutate()}>{t('notifications.markAll')}</Button>}
      />
      <div className="flex flex-wrap gap-3">
        <SearchField label={t('notifications.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
        <StatusFilter label={t('notifications.status')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[
          { value: 'all', label: t('notifications.all') },
          { value: 'unread', label: t('notifications.unread') },
          { value: 'read', label: t('notifications.read') },
        ]} />
      </div>
      <DataTableCard title={t('notifications.title')} note={t('notifications.channel')}>
        {query.isLoading ? <Skeleton className="h-40" /> : null}
        {query.isError ? <div className="p-5"><ErrorState message={query.error instanceof ApiRequestError ? query.error.message : t('common.error')} onRetry={() => void query.refetch()} retryLabel={t('common.retry')} /></div> : null}
        <table className="data-table">
          <thead>
            <tr>
              <th>{t('notifications.item')}</th>
              <th>{t('notifications.type')}</th>
              <th>{t('notifications.audience')}</th>
              <th>{t('notifications.time')}</th>
              <th>{t('notifications.status')}</th>
              <th><span className="sr-only">{t('notifications.markRead')}</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id}>
                <td>
                  <div className="font-medium">{row.title}</div>
                  <div className="text-[12px] text-[var(--muted)]">{row.body}</div>
                </td>
                <td>{t(`notifications.types.${row.type}`, row.type)}</td>
                <td>{t('notifications.admins')}</td>
                <td>{formatKolkata(row.created_at, i18n.language) ?? ''}</td>
                <td><StatusPill tone={row.read ? 'ok' : 'warn'}>{row.read ? t('notifications.read') : t('notifications.unread')}</StatusPill></td>
                <td>{row.read ? null : <Button type="button" tone="ghost" onClick={() => void one.mutate(row.id)}>{t('notifications.markRead')}</Button>}</td>
              </tr>
            ))}
          </tbody>
        </table>
        <div className="flex items-center justify-between px-4 py-3 text-[12px] text-[var(--muted)]">
          <TablePagination page={page} pages={pages} previousLabel={t('common.previous')} nextLabel={t('common.next')} summary={t('notifications.showing', { count: rows.length, total })} onPrevious={() => setPage((current) => current - 1)} onNext={() => setPage((current) => current + 1)} />
        </div>
      </DataTableCard>
    </div>
  )
}
