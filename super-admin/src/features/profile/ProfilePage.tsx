import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { DetailSection, PlatformPageHeader, UnavailableState } from '@/components/platform'
import { useSession } from '@/features/auth/session'

export function ProfilePage() {
  const { t } = useTranslation()
  const session = useSession()
  const user = session.data?.user
  if (!user) return null

  return (
    <div className="space-y-4">
      <PlatformPageHeader eyebrow={t('dashboard.eyebrow')} title={t('profile.title')} description={t('profile.personal')} />
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <DetailSection title={t('profile.personal')}>
          <dl className="grid gap-3">
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.name')}</dt><dd className="font-medium">{user.name}</dd></div>
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.ownerEmail')}</dt><dd className="font-medium">{user.email ?? t('common.unknown')}</dd></div>
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('companies.ownerMobile')}</dt><dd className="font-medium">{user.mobile ?? t('common.unknown')}</dd></div>
            <div className="flex justify-between gap-3 py-2"><dt className="text-sm text-[var(--muted)]">{t('profile.role')}</dt><dd className="font-medium">{user.platform_role ?? t('common.unknown')}</dd></div>
          </dl>
        </DetailSection>
        <DetailSection title={t('profile.security')}>
          <dl className="grid gap-3">
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('profile.mfa')}</dt><dd className="font-medium">{user.mfa_enabled ? t('profile.mfaOn') : t('profile.mfaOff')}</dd></div>
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('profile.lastLogin')}</dt><dd className="font-medium">{user.last_login_at ?? t('common.unknown')}</dd></div>
            <div className="flex justify-between gap-3 border-b border-[var(--line)] py-2"><dt className="text-sm text-[var(--muted)]">{t('auth.password')}</dt><dd><UnavailableState label={t('profile.passwordOff')} /></dd></div>
            <div className="flex justify-between gap-3 py-2"><dt className="text-sm text-[var(--muted)]">{t('profile.sessionsOff')}</dt><dd><UnavailableState label={t('common.unavailable')} /></dd></div>
          </dl>
          <Link className="mt-4 inline-flex text-sm font-semibold text-primary" to="/mfa">{t('auth.setupMfa')}</Link>
        </DetailSection>
      </div>
    </div>
  )
}
