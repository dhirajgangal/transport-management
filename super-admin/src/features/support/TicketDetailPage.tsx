import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { replyTicket, showTicket, updateTicket } from '@/api/inbox'
import { PlatformPageHeader } from '@/components/platform'
import { Button, ErrorState, Skeleton, TextField } from '@/components/ui'

export function TicketDetailPage() {
  const { t } = useTranslation()
  const { ticketId } = useParams()
  const id = Number(ticketId)
  const queryClient = useQueryClient()
  const ticket = useQuery({ queryKey: ['support-ticket', id], queryFn: ({ signal }) => showTicket(id, signal), enabled: Number.isInteger(id) && id > 0 })
  const refresh = async () => {
    await queryClient.invalidateQueries({ queryKey: ['support-ticket', id] })
    await queryClient.invalidateQueries({ queryKey: ['support-tickets'] })
  }
  const reply = useMutation({ mutationFn: (body: string) => replyTicket(id, body), onSuccess: refresh })
  const save = useMutation({ mutationFn: (body: { priority?: string; status?: string; resolution?: string }) => updateTicket(id, body), onSuccess: refresh })
  const row = ticket.data?.data.ticket

  return (
    <div>
      <PlatformPageHeader eyebrow={t('supportTickets.eyebrow')} title={row ? `${t('supportTickets.ticket')} ${row.number}` : t('supportTickets.ticket')} designGu={t('supportTickets.detailSubtitle')} description={row ? `${row.company?.name ?? ''} · ${row.subject}` : ''} />
      {ticket.isLoading ? <Skeleton className="h-40" /> : null}
      {ticket.isError ? <ErrorState message={ticket.error instanceof ApiRequestError ? ticket.error.message : t('common.error')} onRetry={() => void ticket.refetch()} retryLabel={t('common.retry')} /> : null}
      {row ? (
        <div className="grid gap-3.5 xl:grid-cols-[minmax(0,1.4fr)_minmax(280px,0.8fr)]">
          <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4">
            <h2 className="mb-3 text-[16px] font-bold">{t('supportTickets.conversation')}</h2>
            <div className="space-y-3">
              {(row.messages ?? []).map((message) => (
                <article key={message.id} className="rounded-[12px] bg-[var(--field)] p-3 text-[13px]">
                  <p className="mb-1 font-semibold">{message.author_side === 'platform' ? t('supportTickets.reviewer') : t('supportTickets.tenant')} · {message.author_name}</p>
                  <p>{message.body}</p>
                </article>
              ))}
            </div>
            <form className="mt-4" onSubmit={(event) => {
              event.preventDefault()
              const body = String(new FormData(event.currentTarget).get('body') ?? '')
              event.currentTarget.reset()
              void reply.mutate(body)
            }}>
              <label className="text-[13px]">{t('supportTickets.reply')}<textarea name="body" required maxLength={2000} className="mt-1 min-h-20 w-full rounded-[9px] border border-[var(--line)] px-3 py-2 text-[13px]" /></label>
              <div className="mt-2 flex justify-end"><Button type="submit" disabled={reply.isPending}>{t('supportTickets.send')}</Button></div>
            </form>
          </section>
          <form className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-4" onSubmit={(event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            void save.mutate({ priority: String(form.get('priority')), status: String(form.get('status')), resolution: String(form.get('resolution') ?? '') })
          }}>
            <h2 className="mb-3 text-[16px] font-bold">{t('supportTickets.details')}</h2>
            <label className="mb-3 block text-[13px]">{t('supportTickets.status')}
              <select name="status" defaultValue={row.status} className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] px-3 text-[13px]">
                <option value="open">{t('supportTickets.open')}</option>
                <option value="pending">{t('supportTickets.pending')}</option>
                <option value="resolved">{t('supportTickets.resolved')}</option>
              </select>
            </label>
            <label className="mb-3 block text-[13px]">{t('supportTickets.priority')}
              <select name="priority" defaultValue={row.priority} className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] px-3 text-[13px]">
                <option value="low">{t('supportTickets.low')}</option>
                <option value="normal">{t('supportTickets.normal')}</option>
                <option value="high">{t('supportTickets.high')}</option>
              </select>
            </label>
            <label className="mb-3 block text-[13px]">{t('supportTickets.resolution')}<TextField name="resolution" defaultValue={row.resolution ?? ''} maxLength={500} /></label>
            <p className="mb-3 text-[13px]">{t('supportTickets.company')}: {row.company?.name}</p>
            {save.isError ? <p className="mb-2 text-[13px] text-[#BE123C]">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</p> : null}
            <Button type="submit" disabled={save.isPending}>{t('common.save')}</Button>
          </form>
        </div>
      ) : null}
    </div>
  )
}
