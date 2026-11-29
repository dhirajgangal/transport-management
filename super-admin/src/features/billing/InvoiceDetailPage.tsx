import type { ReactNode } from 'react'
import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { downloadInvoicePdf, latestInvoicePayment, recordManualPayment, showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import { CompactKpiCard, DataTableCard, KpiGrid, PlatformPageHeader, StatusPill, UnavailableState } from '@/components/platform'
import { Button, Card, ErrorState, Skeleton, TextField } from '@/components/ui'
import { fromCents, outstandingCents, receivedCents } from '@/features/billing/amounts'
import { isSyntheticProvider } from '@/features/subscriptions/limits'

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
  const queryClient = useQueryClient()
  const [reference, setReference] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const invoice = billing.data?.data.invoices.find((row) => row.id === invoiceId)
  const payments = billing.data?.data.payments ?? []
  const payment = latestInvoicePayment(payments, invoice?.id)
  const received = invoice ? fromCents(receivedCents(invoice, payments)) : '0.00'
  const outstanding = invoice ? fromCents(outstandingCents(invoice, payments)) : '0.00'
  const payable = invoice !== undefined && invoice.status === 'issued' && outstandingCents(invoice, payments) > 0
  const pay = useMutation({
    mutationFn: () => recordManualPayment(invoiceId, reference.trim()),
    onSuccess: () => {
      setReference('')
      setNotice(null)
      void queryClient.invalidateQueries({ queryKey: ['platform-billing', companyId] })
      void queryClient.invalidateQueries({ queryKey: ['platform-subscription', companyId] })
    },
    onError: (error) => setNotice(error instanceof ApiRequestError ? error.message : t('common.error')),
  })

  return (
    <div className="space-y-4">
      <PlatformPageHeader
        eyebrow={t('saas.eyebrow')}
        title={invoice ? `${t('saas.invoice')} ${invoice.invoice_number}` : t('saas.invoice')}
        designGu={t('saas.invoiceDetailGu')}
        description={t('saas.billingHelp')}
        actions={<Button type="button" disabled={!invoice} onClick={() => invoice && void downloadInvoicePdf(invoice.id, invoice.invoice_number)}>{t('saas.download')}</Button>}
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
            <CompactKpiCard label={t('saas.received')} value={<DecimalValue value={received} currency={invoice.currency} />} hint={t('saas.receivedHint')} />
            <CompactKpiCard label={t('saas.balance')} value={<DecimalValue value={outstanding} currency={invoice.currency} />} hint={t('saas.outstandingHint')} />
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
          <DataTableCard title={t('saas.lineItems')}>
            {(invoice.lines ?? []).length === 0 ? <p className="px-5 py-6 text-[13px] text-[var(--muted)]">{t('saas.noLines')}</p> : (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>{t('saas.invoice')}</th>
                    <th>{t('saas.amount')}</th>
                    <th>{t('saas.total')}</th>
                  </tr>
                </thead>
                <tbody>
                  {(invoice.lines ?? []).map((line, index) => (
                    <tr key={`${line.description ?? 'line'}-${index}`}>
                      <td>{line.description}</td>
                      <td><DecimalValue value={line.unit_amount} currency={invoice.currency} /></td>
                      <td><DecimalValue value={line.line_total} currency={invoice.currency} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </DataTableCard>
          {notice ? <p role="alert" className="rounded-[12px] border border-danger/40 bg-[var(--surface)] px-4 py-3 text-[13px]">{notice}</p> : null}
          {payable ? (
            <Card title={t('saas.manualPay')}>
              <form className="flex flex-wrap items-end gap-2" onSubmit={(event) => { event.preventDefault(); if (reference.trim()) pay.mutate() }}>
                <label className="min-w-60 flex-1 text-[12px] font-semibold">
                  {t('saas.paymentReference')}
                  <TextField className="mt-1 font-normal" value={reference} onChange={(event) => setReference(event.target.value)} />
                </label>
                <Button type="submit" disabled={pay.isPending || reference.trim() === ''}>{t('saas.manualPay')}</Button>
              </form>
              <p className="mt-2 text-[12px] text-[var(--muted)]">{t('saas.outstandingHint')}</p>
            </Card>
          ) : null}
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
