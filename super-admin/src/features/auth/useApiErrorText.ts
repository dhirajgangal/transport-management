import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'

/** A readable, translated reason for a failed request. Server faults also show the HTTP status. */
export function useApiErrorText() {
  const { t } = useTranslation()
  return (error: unknown): string => {
    // fetch rejects with TypeError when no response arrives at all.
    if (!(error instanceof ApiRequestError)) return t(error instanceof TypeError ? 'errors.codes.network_error' : 'common.error')
    const field = Object.values(error.fieldErrors)[0]?.[0]
    const text = field ?? t(`errors.codes.${error.code}`, { defaultValue: error.message })
    return error.status >= 500 ? `${text} (HTTP ${error.status})` : text
  }
}
