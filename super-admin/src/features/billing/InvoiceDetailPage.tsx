import { Download } from 'lucide-react'
import type { ReactNode } from 'react'
import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useCompanyCrumb } from '@/features/billing/useCompanyCrumb'
import { useParams } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { downloadInvoicePdf, latestInvoicePayment, recordManualPayment, showBilling } from '@/api/platform'
import { DecimalValue } from '@/components/DecimalValue'
import { DataTable, PageHeader, SummaryStrip, UnavailableState } from '@/components/platform'
import { toast } from '@/components/toast'
import { Alert, Button, Card, DescriptionList, DescriptionRow, EmptyState, ErrorState, Field, LoadingState, StatusBadge, TextField } from '@/components/ui'
import { fromCents, outstandingCents, receivedCents } from '@/features/billing/amounts'
import { isSyntheticProvider } from '@/features/subscriptions/limits'

export function InvoiceDetailPage() {
  const { t } = useTranslation()
  const params = useParams()
  const companyId = Number(params.companyId)
  const invoiceId = Number(params.invoiceId)
  useCompanyCrumb(companyId)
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
      toast(t('saas.actionDone'))
      void queryClient.invalidateQueries({ queryKey: ['platform-billing', companyId] })
      void queryClient.invalidateQueries({ queryKey: ['platform-subscription', companyId] })
    },
    onError: (error) => setNotice(error instanceof ApiRequestError ? error.message : t('common.error')),
  })

  return (
    <div className="space-y-3">
      <PageHeader
        title={invoice ? `${t('saas.invoice')} ${invoice.invoice_number}` : t('saas.invoice')}
        description={t('saas.billingHelp')}
        actions={<Button type="button" tone="secondary" disabled={!invoice} onClick={() => invoice && void downloadInvoicePdf(invoice.id, invoice.invoice_number)}><Download aria-hidden="true" className="size-4" />{t('saas.download')}</Button>}
      />
      {billing.isLoading ? <LoadingState label={t('common.loading')} /> : null}
      {billing.isError ? (
        <ErrorState
          message={billing.error instanceof ApiRequestError ? billing.error.message : t('common.error')}
          onRetry={() => void billing.refetch()}
          retryLabel={t('common.retry')}
        />
      ) : null}
      {billing.data && !invoice ? <EmptyState title={t('common.unavailable')} /> : null}
      {invoice ? (
        <>
          <SummaryStrip
            items={[
              { label: t('saas.total'), value: <DecimalValue value={invoice.total} currency={invoice.currency} />, hint: t('saas.priceHint'), testId: 'invoice-total' },
              { label: t('saas.received'), value: <DecimalValue value={received} currency={invoice.currency} />, hint: t('saas.receivedHint') },
              { label: t('saas.balance'), value: <DecimalValue value={outstanding} currency={invoice.currency} />, hint: t('saas.outstandingHint') },
              { label: t('saas.status'), value: <StatusBadge>{t(`saas.billingStatus.${invoice.status}`, { defaultValue: invoice.status })}</StatusBadge>, hint: invoice.currency },
            ]}
          />
          <div className="grid items-start gap-3 lg:grid-cols-2">
            <Card title={t('saas.invoice')}>
              <DescriptionList>
                <Row label={t('saas.subtotal')} value={<DecimalValue value={invoice.subtotal} currency={invoice.currency} />} />
                <Row label={t('saas.tax')} value={<DecimalValue value={invoice.tax_total} currency={invoice.currency} />} />
                <Row label={t('saas.total')} value={<DecimalValue value={invoice.total} currency={invoice.currency} />} />
                <Row label={t('saas.currency')} value={invoice.currency} />
              </DescriptionList>
            </Card>
            <Card title={t('saas.columnReference')}>
              <DescriptionList>
                <Row label={t('saas.payment')} value={payment ? String(payment.id) : null} />
                <Row label={t('saas.columnProvider')} value={payment ? `${payment.provider}${isSyntheticProvider(payment.provider) ? ` · ${t('saas.syntheticPayment')}` : ''}` : null} />
                <Row label={t('saas.columnReference')} value={payment?.provider_reference ?? null} />
                <Row label={t('saas.amount')} value={payment ? <DecimalValue value={payment.amount} currency={payment.currency} /> : null} />
              </DescriptionList>
            </Card>
          </div>
          <DataTable title={t('saas.lineItems')}>
            {(invoice.lines ?? []).length === 0 ? <div className="border-t border-line"><EmptyState compact title={t('saas.noLines')} /></div> : (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>{t('saas.invoice')}</th>
                    <th className="num">{t('saas.amount')}</th>
                    <th className="num">{t('saas.total')}</th>
                  </tr>
                </thead>
                <tbody>
                  {(invoice.lines ?? []).map((line, index) => (
                    <tr key={`${line.description ?? 'line'}-${index}`}>
                      <td>{line.description}</td>
                      <td className="num"><DecimalValue value={line.unit_amount} currency={invoice.currency} /></td>
                      <td className="num"><DecimalValue value={line.line_total} currency={invoice.currency} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </DataTable>
          {notice ? <Alert tone="bad">{notice}</Alert> : null}
          {payable ? (
            <Card title={t('saas.manualPay')}>
              <form className="flex flex-wrap items-end gap-2" onSubmit={(event) => { event.preventDefault(); if (reference.trim()) pay.mutate() }}>
                <Field label={t('saas.paymentReference')} required className="min-w-60 flex-1">
                  <TextField value={reference} onChange={(event) => setReference(event.target.value)} />
                </Field>
                <Button type="submit" loading={pay.isPending} disabled={reference.trim() === ''}>{t('saas.manualPay')}</Button>
              </form>
              <p className="mt-2 text-xs text-muted">{t('saas.outstandingHint')}</p>
            </Card>
          ) : null}
          <p className="text-xs text-muted">{t('saas.readOnly')}</p>
        </>
      ) : null}
    </div>
  )
}

function Row({ label, value }: { label: string; value: ReactNode }) {
  const { t } = useTranslation()
  return <DescriptionRow label={label}>{value ?? <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
}
