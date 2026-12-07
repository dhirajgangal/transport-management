import { Plus } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { listCompanies } from '@/api/companies'
import { ApiRequestError } from '@/api/errors'
import { createTicket, listTickets } from '@/api/inbox'
import { Modal } from '@/components/overlays'
import { DataTable, FilterBar, FilterSelect, PageHeader, Pagination, RowLink, rowTitle, SearchInput } from '@/components/platform'
import { toast } from '@/components/toast'
import { Alert, Button, EmptyState, Field, Select, StatusBadge, TextArea, TextField, type Tone } from '@/components/ui'
import { formatKolkata } from '@/lib/datetime'

export function SupportTicketsPage() {
  const { t, i18n } = useTranslation()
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
      toast(t('saas.actionDone'))
      await queryClient.invalidateQueries({ queryKey: ['support-tickets'] })
      await queryClient.invalidateQueries({ queryKey: ['platform-notification-count'] })
    },
  })
  const rows = tickets.data?.data.tickets ?? []
  const total = tickets.data?.meta?.total ?? 0
  const pages = Math.max(1, Math.ceil(total / (tickets.data?.meta?.per_page || 20)))
  const tone = (value: string): Tone => (value === 'resolved' ? 'ok' : value === 'high' || value === 'open' ? 'warn' : 'neutral')
  const close = () => {
    setCreating(false)
    save.reset()
  }

  return (
    <div>
      <PageHeader title={t('supportTickets.title')} description={t('supportTickets.lead')} actions={<Button type="button" onClick={() => setCreating(true)}><Plus aria-hidden="true" className="size-4" />{t('supportTickets.new')}</Button>} />
      {creating ? (
        <Modal
          size="md"
          title={t('supportTickets.new')}
          locked={save.isPending}
          onClose={close}
          onSubmit={(event) => {
            event.preventDefault()
            // The dialog is a no-validate form, so the browser's own required check is asked for here.
            if (!event.currentTarget.reportValidity()) return
            const form = new FormData(event.currentTarget)
            void save.mutate({ company_id: Number(form.get('company_id')), subject: String(form.get('subject') ?? ''), body: String(form.get('body') ?? ''), priority: String(form.get('priority') ?? 'normal') })
          }}
          footer={(
            <>
              <Button type="button" tone="secondary" disabled={save.isPending} onClick={close}>{t('common.cancel')}</Button>
              <Button type="submit" loading={save.isPending}>{t('common.save')}</Button>
            </>
          )}
        >
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('supportTickets.company')} required>
              <Select name="company_id" required>
                <option value="">{t('supportTickets.chooseCompany')}</option>
                {(companies.data?.data.companies ?? []).map((company) => <option key={company.id} value={company.id}>{company.name}</option>)}
              </Select>
            </Field>
            <Field label={t('supportTickets.priority')}>
              <Select name="priority" defaultValue="normal">
                <option value="low">{t('supportTickets.low')}</option>
                <option value="normal">{t('supportTickets.normal')}</option>
                <option value="high">{t('supportTickets.high')}</option>
              </Select>
            </Field>
            <Field label={t('supportTickets.subject')} required className="sm:col-span-2"><TextField name="subject" required maxLength={160} /></Field>
            <Field label={t('supportTickets.message')} required className="sm:col-span-2"><TextArea name="body" required maxLength={2000} /></Field>
            {save.isError ? <Alert tone="bad" className="sm:col-span-2">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</Alert> : null}
          </div>
        </Modal>
      ) : null}
      <DataTable
        title={t('supportTickets.title')}
        note={t('supportTickets.note')}
        loading={tickets.isLoading}
        error={tickets.isError ? (tickets.error instanceof ApiRequestError ? tickets.error.message : t('common.error')) : null}
        onRetry={() => void tickets.refetch()}
        toolbar={(
          <FilterBar>
            <SearchInput label={t('supportTickets.search')} value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
            <FilterSelect label={t('supportTickets.status')} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[
              { value: 'all', label: t('supportTickets.all') },
              { value: 'open', label: t('supportTickets.open') },
              { value: 'pending', label: t('supportTickets.pending') },
              { value: 'resolved', label: t('supportTickets.resolved') },
            ]} />
          </FilterBar>
        )}
        footer={<Pagination page={page} pages={pages} summary={t('supportTickets.showing', { count: rows.length, total })} onPrevious={() => setPage((current) => current - 1)} onNext={() => setPage((current) => current + 1)} />}
      >
        {rows.length > 0 ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('supportTickets.ticket')}</th>
                <th>{t('supportTickets.company')}</th>
                <th>{t('supportTickets.subject')}</th>
                <th>{t('supportTickets.priority')}</th>
                <th>{t('supportTickets.updated')}</th>
                <th>{t('supportTickets.status')}</th>
                <th className="actions"><span className="sr-only">{t('saas.open')}</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((ticket) => (
                <tr key={ticket.id}>
                  <td className="nowrap"><Link className={rowTitle} to={`/support/${ticket.id}`}>{ticket.number}</Link></td>
                  <td>{ticket.company?.name}</td>
                  <td>{ticket.subject}</td>
                  <td><StatusBadge tone={tone(ticket.priority)}>{t(`supportTickets.${ticket.priority}`)}</StatusBadge></td>
                  <td className="nowrap">{formatKolkata(ticket.updated_at, i18n.language) ?? ''}</td>
                  <td><StatusBadge tone={tone(ticket.status)}>{t(`supportTickets.${ticket.status}`)}</StatusBadge></td>
                  <td className="actions"><RowLink label={ticket.number} to={`/support/${ticket.id}`} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : tickets.data ? <div className="border-t border-line"><EmptyState compact title={t('common.empty')} /></div> : null}
      </DataTable>
    </div>
  )
}
