import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { listCompanies } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { createTicket, listTickets } from '@/api/inbox'
import { DataTableCard, PlatformPageHeader, SearchField, StatusFilter, StatusPill, TablePagination, TableRowActions } from '@/components/platform'
import { Button, ErrorState, Skeleton, TextField } from '@/components/ui'

export function SupportTicketsPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('all')
  const [search, setSearch] = useState('')
  const [creating, setCreating] = useState(false)
  const tickets = useQuery({ queryKey: ['support-tickets', page, status, search], queryFn: ({ signal }) => listTickets({ page, status, q: search }, signal) })
  const companies = useQuery({ queryKey: ['ticket-companies'], queryFn: ({ signal }) => listCompanies({ page: 1, perPage: 100 }, signal), enabled: creating })
  const save = useMutation({
    mutationFn: createTicket,
    onSuccess: async () => {
      setCreating(false)
      await queryClient.invalidateQueries({ queryKey: ['support-tickets'] })
      await queryClient.invalidateQueries({ queryKey: ['platform-notification-count'] })
    },
  })
  const rows = tickets.data?.data.tickets ?? []
  const total = tickets.data?.meta?.total ?? 0
  const pages = Math.max(1, Math.ceil(total / (tickets.data?.meta?.per_page || 20)))
  const tone = (value: string) => (value === 'resolved' ? 'ok' : value === 'high' || value === 'open' ? 'warn' : 'neutral') as 'ok' | 'warn' | 'neutral'

  return (
    <div className="space-y-4">
      <PlatformPageHeader eyebrow={t('supportTickets.eyebrow')} title={t('supportTickets.title')} designGu={t('supportTickets.subtitle')} description={t('supportTickets.lead')} actions={<Button type="button" onClick={() => setCreating(true)}>{t('supportTickets.new')}</Button>} />
      <div className="flex flex-wrap gap-3">
        <SearchField label={t('supportTickets.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
        <StatusFilter label={t('supportTickets.status')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[
          { value: 'all', label: t('supportTickets.all') },
          { value: 'open', label: t('supportTickets.open') },
          { value: 'pending', label: t('supportTickets.pending') },
          { value: 'resolved', label: t('supportTickets.resolved') },
        ]} />
      </div>
      {save.isError ? <p className="text-[13px] text-[#BE123C]">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</p> : null}
      {creating ? (
        <form className="grid gap-3 rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4 md:grid-cols-2" onSubmit={(event) => {
          event.preventDefault()
          const form = new FormData(event.currentTarget)
          void save.mutate({ company_id: Number(form.get('company_id')), subject: String(form.get('subject') ?? ''), body: String(form.get('body') ?? ''), priority: String(form.get('priority') ?? 'normal') })
        }}>
          <label className="text-[13px]">{t('supportTickets.company')}
            <select name="company_id" required className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] px-3 text-[13px]">
              <option value="">{t('supportTickets.chooseCompany')}</option>
              {(companies.data?.data.companies ?? []).map((company) => <option key={company.id} value={company.id}>{company.name}</option>)}
            </select>
          </label>
          <label className="text-[13px]">{t('supportTickets.priority')}
            <select name="priority" defaultValue="normal" className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] px-3 text-[13px]">
              <option value="low">{t('supportTickets.low')}</option>
              <option value="normal">{t('supportTickets.normal')}</option>
              <option value="high">{t('supportTickets.high')}</option>
            </select>
          </label>
          <label className="text-[13px] md:col-span-2">{t('supportTickets.subject')}<TextField name="subject" required maxLength={160} /></label>
          <label className="text-[13px] md:col-span-2">{t('supportTickets.message')}<textarea name="body" required maxLength={2000} className="mt-1 min-h-20 w-full rounded-[9px] border border-[var(--line)] px-3 py-2 text-[13px]" /></label>
          <div className="flex justify-end gap-2 md:col-span-2">
            <Button type="button" tone="ghost" onClick={() => setCreating(false)}>{t('common.cancel')}</Button>
            <Button type="submit" disabled={save.isPending}>{t('common.save')}</Button>
          </div>
        </form>
      ) : null}
      <DataTableCard title={t('supportTickets.title')} note={t('supportTickets.note')}>
        {tickets.isLoading ? <Skeleton className="h-40" /> : null}
        {tickets.isError ? <div className="p-5"><ErrorState message={tickets.error instanceof ApiRequestError ? tickets.error.message : t('common.error')} onRetry={() => void tickets.refetch()} retryLabel={t('common.retry')} /></div> : null}
        <table className="data-table">
          <thead>
            <tr>
              <th>{t('supportTickets.ticket')}</th>
              <th>{t('supportTickets.company')}</th>
              <th>{t('supportTickets.subject')}</th>
              <th>{t('supportTickets.priority')}</th>
              <th>{t('supportTickets.updated')}</th>
              <th>{t('supportTickets.status')}</th>
              <th><span className="sr-only">{t('common.confirm')}</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((ticket) => (
              <tr key={ticket.id}>
                <td><Link className="font-medium" to={`/support/${ticket.id}`}>{ticket.number}</Link></td>
                <td>{ticket.company?.name}</td>
                <td>{ticket.subject}</td>
                <td><StatusPill tone={tone(ticket.priority)}>{t(`supportTickets.${ticket.priority}`)}</StatusPill></td>
                <td>{ticket.updated_at ? new Date(ticket.updated_at).toLocaleString() : ''}</td>
                <td><StatusPill tone={tone(ticket.status)}>{t(`supportTickets.${ticket.status}`)}</StatusPill></td>
                <td><TableRowActions label={ticket.number} to={`/support/${ticket.id}`} /></td>
              </tr>
            ))}
          </tbody>
        </table>
        <div className="flex items-center justify-between px-4 py-3 text-[12px] text-[var(--muted)]">
          <TablePagination page={page} pages={pages} previousLabel={t('common.previous')} nextLabel={t('common.next')} summary={t('supportTickets.showing', { count: rows.length, total })} onPrevious={() => setPage((current) => current - 1)} onNext={() => setPage((current) => current + 1)} />
        </div>
      </DataTableCard>
    </div>
  )
}
