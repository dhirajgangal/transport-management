import { useTranslation } from 'react-i18next'
import { useSession } from '@/features/auth/session'

/**
 * Platform role permissions on the client (owner decision D1). Only super admins may change platform
 * data. Support is read-only. While the session is loading, or when the role is missing or unknown, writes
 * stay disabled. The server enforces the same rule (`platform.role`); this only avoids offering
 * controls the server will refuse.
 */
export function useCanManagePlatform(): boolean {
  const session = useSession()
  return session.data?.user?.platform_role === 'super_admin'
}

/** A muted line explaining why write controls are disabled. Renders nothing for super admins. */
export function ReadOnlyNotice() {
  const { t } = useTranslation()
  const canManage = useCanManagePlatform()
  if (canManage) return null
  return <p className="text-sm text-[var(--muted)]" data-testid="read-only-notice">{t('access.readOnly')}</p>
}
