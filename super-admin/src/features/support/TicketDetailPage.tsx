import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { replyTicket, showTicket, updateTicket } from '@/api/inbox'
import { PageHeader } from '@/components/platform'
import { toast } from '@/components/toast'
import { Alert, Button, Card, DescriptionList, DescriptionRow, ErrorState, Field, LoadingState, Select, TextArea, TextField } from '@/components/ui'
import { cn } from '@/lib/cn'
import { useCrumbName } from '@/components/shell/crumbName'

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
  const save = useMutation({ mutationFn: (body: { priority?: string; status?: string; resolution?: string }) => updateTicket(id, body), onSuccess: async () => { toast(t('saas.actionDone')); await refresh() } })
  const row = ticket.data?.data.ticket
  useCrumbName(row?.number)

  return (
    <div>
      <PageHeader title={row ? `${t('supportTickets.ticket')} ${row.number}` : t('supportTickets.ticket')} description={row ? `${row.company?.name ?? ''} · ${row.subject}` : ''} />
      {ticket.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {ticket.isError ? <ErrorState message={ticket.error instanceof ApiRequestError ? ticket.error.message : t('common.error')} onRetry={() => void ticket.refetch()} retryLabel={t('common.retry')} /> : null}
      {row ? (
        <div className="grid items-start gap-3 xl:grid-cols-[minmax(0,1.6fr)_minmax(18rem,1fr)]">
          <Card title={t('supportTickets.conversation')}>
            <div className="space-y-2">
              {(row.messages ?? []).map((message) => (
                <article key={message.id} className={cn('rounded-control border border-line p-3 text-sm', message.author_side === 'platform' ? 'ml-6 bg-info-soft' : 'mr-6 bg-subtle')}>
                  <p className="mb-1 text-xs font-semibold">{message.author_side === 'platform' ? t('supportTickets.reviewer') : t('supportTickets.tenant')} · {message.author_name}</p>
                  <p className="break-words whitespace-pre-wrap">{message.body}</p>
                </article>
              ))}
            </div>
            <form className="mt-3 border-t border-line pt-3" onSubmit={(event) => {
              event.preventDefault()
              const body = String(new FormData(event.currentTarget).get('body') ?? '')
              event.currentTarget.reset()
              void reply.mutate(body)
            }}>
              <Field label={t('supportTickets.reply')} required><TextArea name="body" required maxLength={2000} /></Field>
              {reply.isError ? <Alert tone="bad" className="mt-2">{reply.error instanceof ApiRequestError ? reply.error.message : t('common.error')}</Alert> : null}
              <div className="mt-2 flex justify-end"><Button type="submit" loading={reply.isPending}>{t('supportTickets.send')}</Button></div>
            </form>
          </Card>
          <Card title={t('supportTickets.details')}>
            <form className="grid gap-3" onSubmit={(event) => {
              event.preventDefault()
              const form = new FormData(event.currentTarget)
              void save.mutate({ priority: String(form.get('priority')), status: String(form.get('status')), resolution: String(form.get('resolution') ?? '') })
            }}>
              <DescriptionList>
                <DescriptionRow label={t('supportTickets.company')}>{row.company?.name}</DescriptionRow>
              </DescriptionList>
              <Field label={t('supportTickets.status')}>
                <Select name="status" defaultValue={row.status}>
                  <option value="open">{t('supportTickets.open')}</option>
                  <option value="pending">{t('supportTickets.pending')}</option>
                  <option value="resolved">{t('supportTickets.resolved')}</option>
                </Select>
              </Field>
              <Field label={t('supportTickets.priority')}>
                <Select name="priority" defaultValue={row.priority}>
                  <option value="low">{t('supportTickets.low')}</option>
                  <option value="normal">{t('supportTickets.normal')}</option>
                  <option value="high">{t('supportTickets.high')}</option>
                </Select>
              </Field>
              <Field label={t('supportTickets.resolution')}><TextField name="resolution" defaultValue={row.resolution ?? ''} maxLength={500} /></Field>
              {save.isError ? <Alert tone="bad">{save.error instanceof ApiRequestError ? save.error.message : t('common.error')}</Alert> : null}
              <div className="flex justify-end"><Button type="submit" loading={save.isPending}>{t('common.save')}</Button></div>
            </form>
          </Card>
        </div>
      ) : null}
    </div>
  )
}
