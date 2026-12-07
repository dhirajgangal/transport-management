import { useCompanyCrumb } from '@/features/billing/useCompanyCrumb'
import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ApiRequestError } from '@/api/errors'
import { showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import {
  DataTable,
  FilterBar,
  FilterSelect,
  PageHeader,
  RowLink,
  rowTitle,
  SearchInput,
  textLink,
  UnavailableState,
} from '@/components/platform'
import { DateField, EmptyState, ErrorState, LoadingState, StatusBadge } from '@/components/ui'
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
  useCompanyCrumb(companyId)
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
    if (invoiceId === null || invoiceId === undefined) return <span className="text-muted">{t('saas.unlinkedPayment')}</span>
    const invoice = invoices.find((row) => row.id === invoiceId)
    return <Link className={textLink} to={`/subscriptions/${companyId}/invoices/${invoiceId}`}>{invoice?.invoice_number ?? t('saas.invoiceRef', { id: invoiceId })}</Link>
  }
  const atLimit = invoices.length >= BILLING_RECORD_LIMIT || payments.length >= BILLING_RECORD_LIMIT

  return (
    <div className="space-y-3">
      <PageHeader
        title={t('saas.billingTitle')}
        description={t('saas.billingHelp')}
      />
      <p className="text-xs text-muted">{t('saas.gatewayOff')}</p>
      {billing.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {billing.isError ? (
        <ErrorState
          message={billing.error instanceof ApiRequestError ? billing.error.message : t('common.error')}
          onRetry={() => void billing.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {billing.data ? (
        <>
          <DataTable
            title={t('saas.billingTitle')}
            note={atLimit ? t('saas.billingLimitNote', { count: BILLING_RECORD_LIMIT }) : t('saas.billingFilterNote')}
            toolbar={(
              <FilterBar>
                <SearchInput label={t('saas.searchInvoices')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <FilterSelect label={t('saas.invoiceStatusFilter')} value={invoiceStatus} onChange={setInvoiceStatus} options={statusOptions(invoices.map((invoice) => invoice.status))} />
                <DateField className="sm:w-40" aria-label={t('saas.issuedFrom')} title={t('saas.issuedFrom')} value={issuedFrom} onChange={(event) => setIssuedFrom(event.target.value)} />
                <DateField className="sm:w-40" aria-label={t('saas.issuedTo')} title={t('saas.issuedTo')} value={issuedTo} onChange={(event) => setIssuedTo(event.target.value)} />
              </FilterBar>
            )}
          >
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('saas.columnIssued')}</th>
                  <th className="num">{t('saas.amount')}</th>
                  <th className="num">{t('saas.balance')}</th>
                  <th>{t('saas.columnDue')}</th>
                  <th>{t('saas.status')}</th>
                  <th className="actions"><span className="sr-only">{t('saas.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {shownInvoices.map((invoice) => (
                  <tr key={invoice.id}>
                    <td><Link className={rowTitle} to={`/subscriptions/${companyId}/invoices/${invoice.id}`}>{invoice.invoice_number}</Link></td>
                    <td className="nowrap">{when(invoice.issued_at)}</td>
                    <td className="num" data-testid={`invoice-total-${invoice.id}`}><DecimalValue value={invoice.total} currency={invoice.currency} /></td>
                    <td className="num"><DecimalValue value={fromCents(outstandingCents(invoice, payments))} currency={invoice.currency} /></td>
                    <td className="nowrap">{when(invoice.due_at)}</td>
                    <td><StatusBadge tone={paymentTone(invoice.status)}>{statusLabel(invoice.status)}</StatusBadge></td>
                    <td className="actions"><RowLink label={t('saas.open')} to={`/subscriptions/${companyId}/invoices/${invoice.id}`} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {shownInvoices.length === 0 ? (
              <div className="border-t border-line"><EmptyState compact testId="invoices-empty" title={invoices.length === 0 ? t('saas.noInvoices') : t('saas.noMatches')} /></div>
            ) : null}
          </DataTable>
          <DataTable
            title={t('saas.paymentsTitle')}
            note={t('saas.paymentsHelp')}
            toolbar={(
              <FilterBar>
                <FilterSelect label={t('saas.paymentStatusFilter')} value={paymentStatus} onChange={setPaymentStatus} options={statusOptions(payments.map((payment) => payment.status))} />
              </FilterBar>
            )}
          >
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.payment')}</th>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('saas.columnProvider')}</th>
                  <th>{t('saas.columnReference')}</th>
                  <th className="num">{t('saas.amount')}</th>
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
                      {isSyntheticProvider(payment.provider) ? <span className="ml-2 text-xs text-muted" data-testid="synthetic-payment">{t('saas.syntheticPayment')}</span> : null}
                    </td>
                    <td>{payment.provider_reference ?? <UnavailableState label={t('common.unavailable')} />}</td>
                    <td className="num" data-testid={`payment-amount-${payment.id}`}><DecimalValue value={payment.amount} currency={payment.currency} /></td>
                    <td><StatusBadge tone={paymentTone(payment.status)}>{statusLabel(payment.status)}</StatusBadge></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {shownPayments.length === 0 ? (
              <div className="border-t border-line"><EmptyState compact testId="payments-empty" title={payments.length === 0 ? t('saas.noPayments') : t('saas.noMatches')} /></div>
            ) : null}
          </DataTable>
        </>
      ) : null}
    </div>
  )
}
