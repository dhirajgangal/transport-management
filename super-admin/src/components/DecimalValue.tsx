import { useTranslation } from 'react-i18next'
import { decimalText } from '@/lib/decimal'

export function DecimalValue({ value, currency }: { value: string | null | undefined; currency?: string | null }) {
  const { t } = useTranslation()
  const shown = decimalText(value)
  if (!shown.known) {
    return <span data-testid="unknown-value">{t('common.unknown')}</span>
  }
  return (
    <span className="tabular-nums" data-testid="decimal-value">
      {currency ? `${currency} ${shown.text}` : shown.text}
    </span>
  )
}
