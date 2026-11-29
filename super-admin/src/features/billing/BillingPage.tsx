import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ApiRequestError } from '@/api/errors'
import { showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import {
  DataTableCard,
  PlatformPageHeader,
  SearchField,
  StatusFilter,
  StatusPill,
  TableRowActions,
  TableToolbar,
  UnavailableState,
} from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'
import { fromCents, outstandingCents } from '@/features/billing/amounts'
import { isSyntheticProvider } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'

/** The billing endpoint returns at most this many invoices and this many payment attempts, newest first. */
export const BILLING_RECORD_LIMIT = 100

function distinct(values: string[]): string[] {
  return [...new Set(values)].sort()
}

function paymentTone(status: string): 'ok' | 'warn' | 'bad' {
  if (status === 'verified' || status === 'paid' || status === 'succeeded') return 'ok'
  if (status === 'failed' || status === 'cancelled') return 'bad'
  return 'warn'
}

export function BillingPage() {
  const { t, i18n } = useTranslation()
  const params = useParams()
  const companyId = Number(params.companyId)
  const billing = useQuery({
    queryKey: ['platform-billing', companyId],
    queryFn: ({ signal }) => showBilling(companyId, signal),
    enabled: Number.isInteger(companyId) && companyId > 0,
  })
  const when = (value: string | null) => formatKolkata(value, i18n.language) ?? t('common.unavailable')
  const [search, setSearch] = useState('')
  const [invoiceStatus, setInvoiceStatus] = useState('all')
  const [paymentStatus, setPaymentStatus] = useState('all')
  const [issuedFrom, setIssuedFrom] = useState('')
  const [issuedTo, setIssuedTo] = useState('')
  const invoices = useMemo(() => billing.data?.data.invoices ?? [], [billing.data])
  const payments = useMemo(() => billing.data?.data.payments ?? [], [billing.data])
  const needle = search.trim().toLowerCase()
  const shownInvoices = invoices.filter((invoice) => {
    const issued = invoice.issued_at?.slice(0, 10) ?? ''
    return (invoiceStatus === 'all' || invoice.status === invoiceStatus)
      && (needle === '' || invoice.invoice_number.toLowerCase().includes(needle))
      && (issuedFrom === '' || issued >= issuedFrom)
      && (issuedTo === '' || (issued !== '' && issued <= issuedTo))
  })
  const shownPayments = payments.filter((payment) => {
    const invoice = invoices.find((row) => row.id === payment.saas_invoice_id)
    const reference = `${payment.provider_reference ?? ''} ${invoice?.invoice_number ?? ''}`.toLowerCase()
    return (paymentStatus === 'all' || payment.status === paymentStatus) && (needle === '' || reference.includes(needle))
  })
  // Known invoice and payment statuses are translated. An unrecognised code is shown as the server sent it.
  const statusLabel = (status: string) => t(`saas.billingStatus.${status}`, { defaultValue: status })
  const statusOptions = (values: string[]) => [
    { value: 'all', label: t('plans.allStatuses') },
    ...distinct(values).map((value) => ({ value, label: statusLabel(value) })),
  ]
  // B1-S2: the server sends the stored invoice link. A link to an invoice outside the latest 100 still opens it by ID.
  const paymentInvoice = (invoiceId: number | null | undefined) => {
    if (invoiceId === null || invoiceId === undefined) return <span className="text-[var(--muted)]">{t('saas.unlinkedPayment')}</span>
    const invoice = invoices.find((row) => row.id === invoiceId)
    return <Link className="font-semibold text-primary" to={`/subscriptions/${companyId}/invoices/${invoiceId}`}>{invoice?.invoice_number ?? t('saas.invoiceRef', { id: invoiceId })}</Link>
  }
  const atLimit = invoices.length >= BILLING_RECORD_LIMIT || payments.length >= BILLING_RECORD_LIMIT

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('saas.billingTitle')}
        designGu={t('saas.billingGu')}
        description={t('saas.billingHelp')}
        actions={<Button type="button" tone="ghost" disabled title={t('saas.exportOff')}>{t('saas.export')}</Button>}
      />
      <p className="text-sm text-[var(--muted)]">{t('saas.gatewayOff')}</p>
      {billing.isLoading ? <Skeleton className="h-40" /> : null}
      {billing.isError ? (
        <ErrorState
          message={billing.error instanceof ApiRequestError ? billing.error.message : t('common.error')}
          onRetry={() => void billing.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {billing.data ? (
        <>
          <DataTableCard
            title={t('saas.billingTitle')}
            note={atLimit ? t('saas.billingLimitNote', { count: BILLING_RECORD_LIMIT }) : t('saas.billingFilterNote')}
            toolbar={(
              <TableToolbar>
                <SearchField label={t('saas.searchInvoices')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <StatusFilter label={t('saas.invoiceStatusFilter')} value={invoiceStatus} onChange={setInvoiceStatus} options={statusOptions(invoices.map((invoice) => invoice.status))} />
                <input className="h-10 rounded-full border border-[var(--line)] bg-[var(--surface)] px-3 text-[13px]" type="date" aria-label={t('saas.issuedFrom')} value={issuedFrom} onChange={(event) => setIssuedFrom(event.target.value)} />
                <input className="h-10 rounded-full border border-[var(--line)] bg-[var(--surface)] px-3 text-[13px]" type="date" aria-label={t('saas.issuedTo')} value={issuedTo} onChange={(event) => setIssuedTo(event.target.value)} />
              </TableToolbar>
            )}
          >
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('saas.columnIssued')}</th>
                  <th>{t('saas.amount')}</th>
                  <th>{t('saas.balance')}</th>
                  <th>{t('saas.columnDue')}</th>
                  <th>{t('saas.status')}</th>
                  <th><span className="sr-only">{t('saas.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {shownInvoices.map((invoice) => (
                  <tr key={invoice.id}>
                    <td><Link className="font-semibold" to={`/subscriptions/${companyId}/invoices/${invoice.id}`}>{invoice.invoice_number}</Link></td>
                    <td>{when(invoice.issued_at)}</td>
                    <td data-testid={`invoice-total-${invoice.id}`}><DecimalValue value={invoice.total} currency={invoice.currency} /></td>
                    <td><DecimalValue value={fromCents(outstandingCents(invoice, payments))} currency={invoice.currency} /></td>
                    <td>{when(invoice.due_at)}</td>
                    <td><StatusPill tone={paymentTone(invoice.status)}>{statusLabel(invoice.status)}</StatusPill></td>
                    <td><TableRowActions label={t('saas.open')} to={`/subscriptions/${companyId}/invoices/${invoice.id}`} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {shownInvoices.length === 0 ? (
              <p className="px-5 py-6 text-sm text-[var(--muted)]" data-testid="invoices-empty">{invoices.length === 0 ? t('saas.noInvoices') : t('saas.noMatches')}</p>
            ) : null}
          </DataTableCard>
          <DataTableCard
            title={t('saas.paymentsTitle')}
            note={t('saas.paymentsHelp')}
            toolbar={(
              <TableToolbar>
                <StatusFilter label={t('saas.paymentStatusFilter')} value={paymentStatus} onChange={setPaymentStatus} options={statusOptions(payments.map((payment) => payment.status))} />
              </TableToolbar>
            )}
          >
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.payment')}</th>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('saas.columnProvider')}</th>
                  <th>{t('saas.columnReference')}</th>
                  <th>{t('saas.amount')}</th>
                  <th>{t('saas.status')}</th>
                </tr>
              </thead>
              <tbody>
                {shownPayments.map((payment) => (
                  <tr key={payment.id}>
                    <td>{payment.id}</td>
                    <td data-testid={`payment-invoice-${payment.id}`}>{paymentInvoice(payment.saas_invoice_id)}</td>
                    <td>
                      {payment.provider}
                      {isSyntheticProvider(payment.provider) ? <span className="ml-2 text-xs text-[var(--muted)]" data-testid="synthetic-payment">{t('saas.syntheticPayment')}</span> : null}
                    </td>
                    <td>{payment.provider_reference ?? <UnavailableState label={t('common.unavailable')} />}</td>
                    <td data-testid={`payment-amount-${payment.id}`}><DecimalValue value={payment.amount} currency={payment.currency} /></td>
                    <td><StatusPill tone={paymentTone(payment.status)}>{statusLabel(payment.status)}</StatusPill></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {shownPayments.length === 0 ? (
              <p className="px-5 py-6 text-sm text-[var(--muted)]" data-testid="payments-empty">{payments.length === 0 ? t('saas.noPayments') : t('saas.noMatches')}</p>
            ) : null}
          </DataTableCard>
        </>
      ) : null}
    </div>
  )
}
