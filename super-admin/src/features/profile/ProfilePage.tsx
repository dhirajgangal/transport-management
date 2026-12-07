import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader, textLink, UnavailableState } from '@/components/platform'
import { Card, DescriptionList, DescriptionRow, StatusBadge } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { AuthenticatorActions, PasswordForm } from '@/features/profile/SecurityActions'
import { formatKolkata } from '@/lib/datetime'

export function ProfilePage() {
  const { t, i18n } = useTranslation()
  const session = useSession()
  const user = session.data?.user
  const [changing, setChanging] = useState(false)
  if (!user) return null

  return (
    <div>
      <PageHeader title={t('profile.title')} description={t('profile.personal')} />
      <div className="grid items-start gap-3 lg:grid-cols-2">
        <Card title={t('profile.personal')}>
          <DescriptionList>
            <DescriptionRow label={t('companies.name')}>{user.name}</DescriptionRow>
            <DescriptionRow label={t('companies.ownerEmail')}>{user.email ?? t('common.unknown')}</DescriptionRow>
            <DescriptionRow label={t('companies.ownerMobile')}>{user.mobile ?? t('common.unknown')}</DescriptionRow>
            <DescriptionRow label={t('profile.role')}>{user.platform_role ? t(`roles.${user.platform_role}`) : t('common.unknown')}</DescriptionRow>
          </DescriptionList>
        </Card>
        <Card title={t('profile.security')}>
          <DescriptionList>
            <DescriptionRow label={t('profile.mfa')}><StatusBadge tone={user.mfa_enabled ? 'ok' : 'warn'}>{user.mfa_enabled ? t('profile.mfaOn') : t('profile.mfaOff')}</StatusBadge></DescriptionRow>
            <DescriptionRow label={t('profile.lastLogin')}>{formatKolkata(user.last_login_at, i18n.language) ?? t('common.unknown')}</DescriptionRow>
            <DescriptionRow label={t('auth.password')}><button type="button" className={textLink} onClick={() => setChanging(true)}>{t('security.changePassword')}</button></DescriptionRow>
            <DescriptionRow label={t('security.sessions')}>{user.platform_role === 'super_admin'
              ? <Link className={textLink} to={`/users/sessions?user=${user.id}`}>{t('security.manageSessions')}</Link>
              : <UnavailableState label={t('common.unavailable')} />}</DescriptionRow>
          </DescriptionList>
        </Card>
        {changing ? <PasswordForm onClose={() => setChanging(false)} /> : null}
        <AuthenticatorActions />
      </div>
    </div>
  )
}
