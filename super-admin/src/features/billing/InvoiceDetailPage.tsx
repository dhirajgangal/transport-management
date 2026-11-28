import type { ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { latestInvoicePayment, showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import { CompactKpiCard, KpiGrid, PlatformPageHeader, StatusPill, UnavailableState } from '@/components/platform'
import { Button, Card, ErrorState, Skeleton } from '@/components/ui'
import { isSyntheticProvider, redactRecord } from '@/features/subscriptions/limits'

export function InvoiceDetailPage() {
  const { t } = useTranslation()
  const params = useParams()
  const companyId = Number(params.companyId)
  const invoiceId = Number(params.invoiceId)
  const billing = useQuery({
    queryKey: ['platform-billing', companyId],
    queryFn: ({ signal }) => showBilling(companyId, signal),
    enabled: companyId > 0,
  })
  const invoice = billing.data?.data.invoices.find((row) => row.id === invoiceId)
  const payment = latestInvoicePayment(billing.data?.data.payments, invoice?.id)
  const snapshot = redactRecord(invoice?.price_snapshot)

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={invoice ? `${t('saas.invoice')} ${invoice.invoice_number}` : t('saas.invoice')}
        designGu={t('saas.invoiceDetailGu')}
        description={t('saas.billingHelp')}
        actions={<Button type="button" disabled title={t('saas.downloadOff')}>{t('saas.download')}</Button>}
      />
      {billing.isLoading ? <Skeleton className="h-40" /> : null}
      {billing.isError ? (
        <ErrorState
          message={billing.error instanceof ApiRequestError ? billing.error.message : t('common.error')}
          onRetry={() => void billing.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {billing.data && !invoice ? <p className="text-sm text-[var(--muted)]">{t('common.unavailable')}</p> : null}
      {invoice ? (
        <>
          <KpiGrid>
            <CompactKpiCard label={t('saas.total')} value={<DecimalValue value={invoice.total} currency={invoice.currency} />} hint={t('saas.priceHint')} testId="invoice-total" />
            <CompactKpiCard label={t('saas.received')} value={<UnavailableState label={t('common.unavailable')} />} hint={t('saas.receivedHint')} />
            <CompactKpiCard label={t('saas.balance')} value={<UnavailableState label={t('common.unavailable')} />} hint={t('saas.balanceHint')} />
            <CompactKpiCard label={t('saas.status')} value={<StatusPill>{t(`saas.billingStatus.${invoice.status}`, { defaultValue: invoice.status })}</StatusPill>} hint={invoice.currency} />
          </KpiGrid>
          <div className="grid gap-4 lg:grid-cols-2">
            <Card title={t('saas.invoice')}>
              <dl className="divide-y divide-[var(--line)] text-sm">
                <Row label={t('saas.subtotal')} value={<DecimalValue value={invoice.subtotal} currency={invoice.currency} />} />
                <Row label={t('saas.tax')} value={<DecimalValue value={invoice.tax_total} currency={invoice.currency} />} />
                <Row label={t('saas.total')} value={<DecimalValue value={invoice.total} currency={invoice.currency} />} />
                <Row label={t('saas.currency')} value={invoice.currency} />
              </dl>
            </Card>
            <Card title={t('saas.columnReference')}>
              <dl className="divide-y divide-[var(--line)] text-sm">
                <Row label={t('saas.payment')} value={payment ? String(payment.id) : null} />
                <Row label={t('saas.columnProvider')} value={payment ? `${payment.provider}${isSyntheticProvider(payment.provider) ? ` · ${t('saas.syntheticPayment')}` : ''}` : null} />
                <Row label={t('saas.columnReference')} value={payment?.provider_reference ?? null} />
                <Row label={t('saas.amount')} value={payment ? <DecimalValue value={payment.amount} currency={payment.currency} /> : null} />
              </dl>
            </Card>
          </div>
          <Card title={t('saas.lineItems')}>
            {snapshot && typeof snapshot === 'object' ? (
              <pre className="overflow-x-auto text-xs" data-testid="invoice-snapshot">{JSON.stringify(snapshot, null, 2)}</pre>
            ) : (
              <p className="text-sm text-[var(--muted)]">{t('saas.noLines')}</p>
            )}
          </Card>
          <p className="text-sm text-[var(--muted)]">{t('saas.readOnly')}</p>
        </>
      ) : null}
    </div>
  )
}

function Row({ label, value }: { label: string; value: ReactNode }) {
  const { t } = useTranslation()
  return (
    <div className="flex justify-between gap-3 py-2">
      <dt className="text-[var(--muted)]">{label}</dt>
      <dd>{value ?? <UnavailableState label={t('common.unavailable')} />}</dd>
    </div>
  )
}
