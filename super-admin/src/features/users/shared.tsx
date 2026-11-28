import * as Menu from '@radix-ui/react-dropdown-menu'
import { MoreHorizontal } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { ApiRequestError } from '@/api/errors'
import type { MailDelivery } from '@/api/platformUsers'
import { PlatformPageHeader } from '@/components/platform'
import { useCanManagePlatform } from '@/features/auth/permissions'

/** User, invitation and session management is for super admins only. The server enforces it. */
export function SuperAdminOnly({ title, children }: { title: string; children: ReactNode }) {
  const { t } = useTranslation()
  if (useCanManagePlatform()) return <>{children}</>
  return (
    <div className="space-y-4">
      <PlatformPageHeader eyebrow={t('team.eyebrow')} title={title} />
      <p className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm" data-testid="super-admin-only">{t('team.superOnly')}</p>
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
  return <p className="rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm text-[var(--muted)]" data-testid="delivery-notice">{text}</p>
}

export function RowMenu({ label, items }: { label: string; items: { label: string; onSelect: () => void; disabled?: boolean }[] }) {
  return (
    <Menu.Root>
      <Menu.Trigger aria-label={label} className="inline-flex h-8 w-8 items-center justify-center rounded-[8px] text-[var(--muted)] hover:bg-black/5">
        <MoreHorizontal size={16} />
      </Menu.Trigger>
      <Menu.Portal>
        <Menu.Content align="end" className="z-40 min-w-44 rounded-[10px] border border-[var(--line)] bg-[var(--surface)] p-1 text-sm text-[var(--ink)] shadow-lg">
          {items.map((item) => (
            <Menu.Item key={item.label} disabled={item.disabled} onSelect={item.onSelect} className="cursor-pointer rounded-[7px] px-3 py-2 outline-none data-[disabled]:cursor-default data-[disabled]:opacity-50 data-[highlighted]:bg-black/5">
              {item.label}
            </Menu.Item>
          ))}
        </Menu.Content>
      </Menu.Portal>
    </Menu.Root>
  )
}
