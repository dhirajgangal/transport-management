import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import type { MailDelivery } from '@/api/platformUsers'
import { PageHeader } from '@/components/platform'
import { Alert } from '@/components/ui'
import { useCanManagePlatform } from '@/features/auth/permissions'

/** User, invitation and session management is for super admins only. The server enforces it. */
export function SuperAdminOnly({ title, children }: { title: string; children: ReactNode }) {
  const { t } = useTranslation()
  if (useCanManagePlatform()) return <>{children}</>
  return (
    <div>
      <PageHeader title={title} />
      <Alert tone="neutral" testId="super-admin-only">{t('team.superOnly')}</Alert>
    </div>
  )
}

export function useErrorText() {
  const { t } = useTranslation()
  return (error: unknown) => error instanceof ApiRequestError
    ? t(`errors.codes.${error.code}`, { defaultValue: error.message })
    : t('common.error')
}

/** States plainly whether invitation mail can leave this system. */
export function DeliveryNotice({ delivery }: { delivery: MailDelivery | undefined }) {
  const { t } = useTranslation()
  if (!delivery) return null
  const text = !delivery.available ? t('team.mailUnavailable') : delivery.real_delivery ? t('team.mailUnverified') : t('team.mailTest')
  return <Alert tone={delivery.available ? 'neutral' : 'warn'} testId="delivery-notice">{text}</Alert>
}
