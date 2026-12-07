import { formatMoney } from '@/lib/decimal'
import { Download } from 'lucide-react'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { downloadInvoicePdf, listPlatformInvoices, listPlatformPayments, type MoneyTotal } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { DataTable, FilterSelect, PageHeader, Pagination, rowTitle, SearchInput, StatCard, StatGrid } from '@/components/platform'
import { Button, EmptyState, StatusBadge, type Tone } from '@/components/ui'

function money(rows: MoneyTotal[] | undefined) {
  if (!rows || rows.length === 0) return '0.00'
  return rows.map((row) => formatMoney(row.amount, row.currency)).join(' · ')
}

function statusTone(status: string): Tone {
  if (status === 'paid' || status === 'succeeded' || status === 'verified') return 'ok'
  if (status === 'failed' || status === 'cancelled') return 'bad'
  return 'warn'
}

export function BillingIndexPage() {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const [invoiceStatus, setInvoiceStatus] = useState('all')
  const [paymentStatus, setPaymentStatus] = useState('all')
  const [invoicePage, setInvoicePage] = useState(1)
  const [paymentPage, setPaymentPage] = useState(1)
  const invoices = useQuery({
    queryKey: ['platform-invoices', search, invoiceStatus, invoicePage],
    queryFn: () => listPlatformInvoices({ search, status: invoiceStatus, page: invoicePage, per_page: 20 }),
  })
  const payments = useQuery({
    queryKey: ['platform-payments', search, paymentStatus, paymentPage],
    queryFn: () => listPlatformPayments({ search, status: paymentStatus, page: paymentPage, per_page: 20 }),
  })
  const invoiceTotal = invoices.data?.meta?.total ?? 0
  const paymentTotal = payments.data?.meta?.total ?? 0
  const invoicePages = Math.max(1, Math.ceil(invoiceTotal / (invoices.data?.meta?.per_page ?? 20)))
  const paymentPages = Math.max(1, Math.ceil(paymentTotal / (payments.data?.meta?.per_page ?? 20)))

  const message = (error: unknown) => (error instanceof ApiRequestError ? error.message : t('common.error'))
  const figure = (rows: MoneyTotal[] | undefined) => <span className="text-xl">{money(rows)}</span>

  return (
    <div>
      <PageHeader
        title={t('billing.indexTitle')}
        description={t('billing.indexHelp')}
        actions={<SearchInput className="w-72 max-w-full" label={t('billing.search')} value={search} onChange={(event) => { setSearch(event.target.value); setInvoicePage(1); setPaymentPage(1) }} />}
      />
      <StatGrid columns={3}>
        <StatCard label={t('billing.paid')} value={figure(invoices.data?.data.summary.paid)} hint={t('billing.paidHint')} />
        <StatCard label={t('billing.pending')} value={figure(invoices.data?.data.summary.pending)} hint={t('billing.pendingHint')} />
        <StatCard label={t('billing.outstanding')} value={figure(invoices.data?.data.summary.outstanding)} hint={t('billing.outstandingHint')} />
      </StatGrid>
      <DataTable
        title={t('billing.invoices')}
        note={t('billing.providerOff')}
        loading={invoices.isLoading}
        error={invoices.isError ? message(invoices.error) : null}
        onRetry={() => void invoices.refetch()}
        action={(
          <FilterSelect
            label={t('billing.status')}
            value={invoiceStatus}
            onChange={(value) => { setInvoiceStatus(value); setInvoicePage(1) }}
            options={[
              { value: 'all', label: t('billing.statusAll') },
              { value: 'issued', label: t('billing.issued') },
              { value: 'paid', label: t('billing.paid') },
            ]}
          />
        )}
        footer={(
          <Pagination
            page={invoicePage}
            pages={invoicePages}
            summary={t('companies.showing', { from: invoiceTotal === 0 ? 0 : (invoicePage - 1) * 20 + 1, to: Math.min(invoicePage * 20, invoiceTotal), total: invoiceTotal })}
            onPrevious={() => setInvoicePage((current) => Math.max(1, current - 1))}
            onNext={() => setInvoicePage((current) => Math.min(invoicePages, current + 1))}
          />
        )}
      >
        {invoices.data ? (
          invoices.data.data.invoices.length > 0 ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('companies.name')}</th>
                  <th>{t('billing.status')}</th>
                  <th className="num">{t('saas.amount')}</th>
                  <th className="num">{t('billing.outstanding')}</th>
                  <th className="actions"><span className="sr-only">{t('saas.download')}</span></th>
                </tr>
              </thead>
              <tbody>
                {invoices.data.data.invoices.map((invoice) => (
                  <tr key={invoice.id}>
                    <td className="nowrap">
                      <Link className={rowTitle} to={`/subscriptions/${invoice.company_id}/invoices/${invoice.id}`}>{invoice.invoice_number}</Link>
                    </td>
                    <td>{invoice.company_name}</td>
                    <td><StatusBadge tone={statusTone(invoice.status)}>{t(`saas.billingStatus.${invoice.status}`, { defaultValue: invoice.status })}</StatusBadge></td>
                    <td className="num">{invoice.currency} {invoice.total}</td>
                    <td className="num">{invoice.currency} {invoice.outstanding}</td>
                    <td className="actions">
                      <Button type="button" size="sm" tone="ghost" onClick={() => void downloadInvoicePdf(invoice.id, invoice.invoice_number)}><Download aria-hidden="true" className="size-3.5" />{t('saas.download')}</Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : <div className="border-t border-line"><EmptyState compact title={t('saas.noInvoices')} /></div>
        ) : null}
      </DataTable>
      <DataTable
        className="mt-3"
        title={t('billing.payments')}
        loading={payments.isLoading}
        error={payments.isError ? message(payments.error) : null}
        onRetry={() => void payments.refetch()}
        action={(
          <FilterSelect
            label={t('billing.status')}
            value={paymentStatus}
            onChange={(value) => { setPaymentStatus(value); setPaymentPage(1) }}
            options={[
              { value: 'all', label: t('billing.statusAll') },
              { value: 'pending', label: t('billing.pending') },
              { value: 'succeeded', label: t('billing.succeeded') },
            ]}
          />
        )}
        footer={(
          <Pagination
            page={paymentPage}
            pages={paymentPages}
            summary={t('companies.showing', { from: paymentTotal === 0 ? 0 : (paymentPage - 1) * 20 + 1, to: Math.min(paymentPage * 20, paymentTotal), total: paymentTotal })}
            onPrevious={() => setPaymentPage((current) => Math.max(1, current - 1))}
            onNext={() => setPaymentPage((current) => Math.min(paymentPages, current + 1))}
          />
        )}
      >
        {payments.data ? (
          payments.data.data.payments.length > 0 ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.paymentReference')}</th>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('companies.name')}</th>
                  <th>{t('billing.status')}</th>
                  <th className="num">{t('saas.amount')}</th>
                </tr>
              </thead>
              <tbody>
                {payments.data.data.payments.map((payment) => (
                  <tr key={payment.id}>
                    <td className="font-medium">{payment.provider_reference ?? payment.provider}</td>
                    <td className="nowrap">{payment.invoice_number}</td>
                    <td>{payment.company_name}</td>
                    <td><StatusBadge tone={statusTone(payment.status)}>{t(`saas.billingStatus.${payment.status}`, { defaultValue: payment.status })}</StatusBadge></td>
                    <td className="num">{payment.currency} {payment.amount}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : <div className="border-t border-line"><EmptyState compact title={t('saas.noPayments')} /></div>
        ) : null}
      </DataTable>
    </div>
  )
}
