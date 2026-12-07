import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import { listNotifications, markAllNotificationsRead, markNotificationRead } from '@/api/inbox'
import { DataTable, FilterBar, FilterSelect, PageHeader, Pagination, SearchInput } from '@/components/platform'
import { Button, EmptyState, StatusBadge } from '@/components/ui'
import { formatKolkata } from '@/lib/datetime'
import { codeLabel, readableText } from '@/i18n/codes'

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
    <div>
      <PageHeader
        title={t('notifications.title')}
        description={t('notifications.lead')}
        actions={<Button type="button" tone="secondary" loading={all.isPending} disabled={(query.data?.meta?.unread_count ?? 0) === 0} onClick={() => void all.mutate()}>{t('notifications.markAll')}</Button>}
      />
      <DataTable
        title={t('notifications.title')}
        note={t('notifications.channel')}
        loading={query.isLoading}
        error={query.isError ? (query.error instanceof ApiRequestError ? query.error.message : t('common.error')) : null}
        onRetry={() => void query.refetch()}
        toolbar={(
          <FilterBar>
            <SearchInput label={t('notifications.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
            <FilterSelect label={t('notifications.status')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[
              { value: 'all', label: t('notifications.all') },
              { value: 'unread', label: t('notifications.unread') },
              { value: 'read', label: t('notifications.read') },
            ]} />
          </FilterBar>
        )}
        footer={<Pagination page={page} pages={pages} summary={t('notifications.showing', { count: rows.length, total })} onPrevious={() => setPage((current) => current - 1)} onNext={() => setPage((current) => current + 1)} />}
      >
        {rows.length > 0 ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('notifications.item')}</th>
                <th>{t('notifications.type')}</th>
                <th>{t('notifications.audience')}</th>
                <th>{t('notifications.time')}</th>
                <th>{t('notifications.status')}</th>
                <th className="actions"><span className="sr-only">{t('notifications.markRead')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>
                    <div className={row.read ? 'font-medium' : 'font-semibold'}>{readableText(row.title, i18n.language)}</div>
                    <div className="text-xs text-muted">{readableText(row.body, i18n.language)}</div>
                  </td>
                  <td>{t(`notifications.types.${row.type}`, codeLabel(row.type, i18n.language))}</td>
                  <td>{t('notifications.admins')}</td>
                  <td className="nowrap">{formatKolkata(row.created_at, i18n.language) ?? ''}</td>
                  <td><StatusBadge tone={row.read ? 'neutral' : 'warn'}>{row.read ? t('notifications.read') : t('notifications.unread')}</StatusBadge></td>
                  <td className="actions">{row.read ? null : <Button type="button" size="sm" tone="ghost" onClick={() => void one.mutate(row.id)}>{t('notifications.markRead')}</Button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : query.data ? <div className="border-t border-line"><EmptyState compact title={t('common.empty')} /></div> : null}
      </DataTable>
    </div>
  )
}
