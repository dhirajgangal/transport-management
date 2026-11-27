import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ApiRequestError } from '@/api/errors'
import { showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import {
  DataTableCard,
  DateRangeFilter,
  FilterButton,
  PlatformPageHeader,
  SearchField,
  StatusFilter,
  StatusPill,
  TableRowActions,
  TableToolbar,
  UnavailableState,
} from '@/components/platform'
import { Button, ErrorState, Skeleton } from '@/components/ui'
import { isSyntheticProvider } from '@/features/subscriptions/limits'
import { formatKolkata } from '@/lib/datetime'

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

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={t('saas.billingTitle')}
        designGu={t('saas.billingGu')}
        description={t('saas.billingHelp')}
        actions={(
          <>
            <Button type="button" disabled title={t('saas.recordOff')}>{t('saas.recordPayment')}</Button>
            <Button type="button" tone="ghost" disabled title={t('saas.exportOff')}>{t('saas.export')}</Button>
          </>
        )}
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
            note={t('saas.recordsNote')}
            toolbar={(
              <TableToolbar>
                <SearchField label={t('common.search')} value="" onChange={() => undefined} disabled />
                <StatusFilter label={t('saas.status')} value="all" onChange={() => undefined} options={[{ value: 'all', label: t('plans.allStatuses') }]} />
                <DateRangeFilter label={t('common.dateRange')} reason={t('saas.dateOff')} />
                <FilterButton label={t('common.filters')} reason={t('saas.filtersOff')} />
              </TableToolbar>
            )}
          >
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.invoice')}</th>
                  <th>{t('saas.columnIssued')}</th>
                  <th>{t('saas.amount')}</th>
                  <th>{t('saas.columnDue')}</th>
                  <th>{t('saas.status')}</th>
                  <th><span className="sr-only">{t('saas.open')}</span></th>
                </tr>
              </thead>
              <tbody>
                {billing.data.data.invoices.map((invoice) => (
                  <tr key={invoice.id}>
                    <td><Link className="font-semibold" to={`/subscriptions/${companyId}/invoices/${invoice.id}`}>{invoice.invoice_number}</Link></td>
                    <td>{when(invoice.issued_at)}</td>
                    <td data-testid={`invoice-total-${invoice.id}`}><DecimalValue value={invoice.total} currency={invoice.currency} /></td>
                    <td>{when(invoice.due_at)}</td>
                    <td><StatusPill tone={paymentTone(invoice.status)}>{invoice.status}</StatusPill></td>
                    <td><TableRowActions label={t('saas.open')} to={`/subscriptions/${companyId}/invoices/${invoice.id}`} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {billing.data.data.invoices.length === 0 ? <p className="px-5 py-6 text-sm text-[var(--muted)]"><UnavailableState label={t('common.unavailable')} /></p> : null}
          </DataTableCard>
          <DataTableCard title={t('saas.paymentsTitle')} note={t('saas.paymentsHelp')}>
            <table className="data-table">
              <thead>
                <tr>
                  <th>{t('saas.payment')}</th>
                  <th>{t('saas.columnProvider')}</th>
                  <th>{t('saas.columnReference')}</th>
                  <th>{t('saas.amount')}</th>
                  <th>{t('saas.status')}</th>
                </tr>
              </thead>
              <tbody>
                {billing.data.data.payments.map((payment) => (
                  <tr key={payment.id}>
                    <td>{payment.id}</td>
                    <td>
                      {payment.provider}
                      {isSyntheticProvider(payment.provider) ? <span className="ml-2 text-xs text-[var(--muted)]" data-testid="synthetic-payment">{t('saas.syntheticPayment')}</span> : null}
                    </td>
                    <td>{payment.provider_reference ?? <UnavailableState label={t('common.unavailable')} />}</td>
                    <td data-testid={`payment-amount-${payment.id}`}><DecimalValue value={payment.amount} currency={payment.currency} /></td>
                    <td><StatusPill tone={paymentTone(payment.status)}>{payment.status}</StatusPill></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {billing.data.data.payments.length === 0 ? <p className="px-5 py-6 text-sm text-[var(--muted)]"><UnavailableState label={t('common.unavailable')} /></p> : null}
          </DataTableCard>
        </>
      ) : null}
    </div>
  )
}
