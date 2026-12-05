import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { downloadInvoicePdf, listPlatformInvoices, listPlatformPayments, type MoneyTotal } from '@/api/platform'
import { ApiRequestError } from '@/api/errors'
import { CompactKpiCard, DataTableCard, KpiGrid, PlatformPageHeader, SearchField, StatusFilter, TablePagination } from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'

function money(rows: MoneyTotal[] | undefined) {
  if (!rows || rows.length === 0) return '0.00'
  return rows.map((row) => `${row.currency} ${row.amount}`).join(' · ')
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

  return (
    <div>
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('billing.indexTitle')}
        designGu={t('billing.indexGu')}
        description={t('billing.indexHelp')}
      />
      <KpiGrid>
        <CompactKpiCard label={t('billing.paid')} value={money(invoices.data?.data.summary.paid)} hint={t('billing.paidHint')} />
        <CompactKpiCard label={t('billing.pending')} value={money(invoices.data?.data.summary.pending)} hint={t('billing.pendingHint')} />
        <CompactKpiCard label={t('billing.outstanding')} value={money(invoices.data?.data.summary.outstanding)} hint={t('billing.outstandingHint')} />
      </KpiGrid>
      <div className="mb-4 flex flex-wrap gap-3">
        <SearchField label={t('billing.search')} value={search} onChange={(event) => { setSearch(event.target.value); setInvoicePage(1); setPaymentPage(1) }} />
      </div>
      <DataTableCard
        title={t('billing.invoices')}
        note={t('billing.providerOff')}
        toolbar={(
          <StatusFilter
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
          <TablePagination
            page={invoicePage}
            pages={invoicePages}
            previousLabel={t('common.previous')}
            nextLabel={t('common.next')}
            summary={t('companies.showing', { from: invoiceTotal === 0 ? 0 : (invoicePage - 1) * 20 + 1, to: Math.min(invoicePage * 20, invoiceTotal), total: invoiceTotal })}
            onPrevious={() => setInvoicePage((current) => Math.max(1, current - 1))}
            onNext={() => setInvoicePage((current) => Math.min(invoicePages, current + 1))}
          />
        )}
      >
        {invoices.isLoading ? <Skeleton className="m-5 h-40" /> : null}
        {invoices.isError ? (
          <div className="p-5">
            <ErrorState message={invoices.error instanceof ApiRequestError ? invoices.error.message : t('common.error')} onRetry={() => void invoices.refetch()} retryLabel={t('common.retry')} />
          </div>
        ) : null}
        {invoices.data ? (
          <table className="data-table">
            <thead>
              <tr>
                <th>{t('saas.invoice')}</th>
                <th>{t('companies.name')}</th>
                <th>{t('billing.status')}</th>
                <th>{t('saas.amount')}</th>
                <th>{t('billing.outstanding')}</th>
                <th><span className="sr-only">{t('saas.download')}</span></th>
              </tr>
            </thead>
            <tbody>
              {invoices.data.data.invoices.map((invoice) => (
                <tr key={invoice.id}>
                  <td>
                    <Link className="font-semibold text-[var(--ink)] hover:text-primary" to={`/subscriptions/${invoice.company_id}/invoices/${invoice.id}`}>{invoice.invoice_number}</Link>
                  </td>
                  <td>{invoice.company_name}</td>
                  <td>{t(`saas.billingStatus.${invoice.status}`, { defaultValue: invoice.status })}</td>
                  <td>{invoice.currency} {invoice.total}</td>
                  <td>{invoice.currency} {invoice.outstanding}</td>
                  <td>
                    <Button type="button" onClick={() => void downloadInvoicePdf(invoice.id, invoice.invoice_number)}>{t('saas.download')}</Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
      </DataTableCard>
      <div className="mt-4">
        <DataTableCard
          title={t('billing.payments')}
          toolbar={(
            <StatusFilter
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
            <TablePagination
              page={paymentPage}
              pages={paymentPages}
              previousLabel={t('common.previous')}
              nextLabel={t('common.next')}
              summary={t('companies.showing', { from: paymentTotal === 0 ? 0 : (paymentPage - 1) * 20 + 1, to: Math.min(paymentPage * 20, paymentTotal), total: paymentTotal })}
              onPrevious={() => setPaymentPage((current) => Math.max(1, current - 1))}
              onNext={() => setPaymentPage((current) => Math.min(paymentPages, current + 1))}
            />
          )}
        >
          {payments.isLoading ? <Skeleton className="m-5 h-24" /> : null}
          {payments.isError ? (
            <div className="p-5">
              <ErrorState message={payments.error instanceof ApiRequestError ? payments.error.message : t('common.error')} onRetry={() => void payments.refetch()} retryLabel={t('common.retry')} />
            </div>
          ) : null}
          {payments.data ? (
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.paymentReference')}</th>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('companies.name')}</th>
                  <th>{t('billing.status')}</th>
                  <th>{t('saas.amount')}</th>
                </tr>
              </thead>
              <tbody>
                {payments.data.data.payments.map((payment) => (
                  <tr key={payment.id}>
                    <td>{payment.provider_reference ?? payment.provider}</td>
                    <td>{payment.invoice_number}</td>
                    <td>{payment.company_name}</td>
                    <td>{t(`saas.billingStatus.${payment.status}`, { defaultValue: payment.status })}</td>
                    <td>{payment.currency} {payment.amount}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : null}
        </DataTableCard>
      </div>
    </div>
  )
}
