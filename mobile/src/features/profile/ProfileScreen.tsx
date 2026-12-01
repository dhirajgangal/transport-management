import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { AccountCard } from '@/features/profile/AccountCard';
import { useLogout } from '@/features/profile/useLogout';
import { useSessionStore } from '@/stores/sessionStore';

type Row = { key: string; icon: KitIconName; title: string; subtitle: string; onPress: () => void };

/**
 * The account screen. For a driver it is the last tab, so it also carries their settings, documents
 * and offline rows; owners and staff reach those from More.
 */
export function ProfileScreen({ root = false }: { root?: boolean }) {
  const { t } = useTranslation();
  const router = useRouter();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const memberships = useSessionStore((state) => state.memberships);
  const logout = useLogout();
  const [notice, setNotice] = useState<{ key: string; text: string } | null>(null);
  const say = (key: string, text: string) => () => setNotice({ key, text });

  const driverRows: Row[] = active?.role === 'driver'
    ? [
        ...(memberships.length > 1
          ? [{ key: 'company', icon: 'partner' as const, title: t('profile.switchCompany'), subtitle: t('company.note'), onPress: () => router.push('/companies') }]
          : []),
        { key: 'settings', icon: 'settings', title: t('settings.title'), subtitle: t('settings.rowSubtitle'), onPress: () => router.push('/(app)/settings') },
        { key: 'expirations', icon: 'document', title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), onPress: () => router.push('/(app)/masters/expirations') },
        { key: 'offline', icon: 'offline', title: t('offline.title'), subtitle: t('offline.subtitle'), onPress: () => router.push('/offline') },
      ]
    : [];

  const rows: Row[] = [
    { key: 'personal', icon: 'profile', title: t('profile.personal'), subtitle: t('profile.contact'), onPress: say('personal', [user?.mobile, user?.email].filter(Boolean).join(' · ') || t('profile.contact')) },
    { key: 'password', icon: 'lock', title: t('profile.password'), subtitle: t('profile.passwordUnavailable'), onPress: say('password', t('profile.passwordUnavailable')) },
    { key: 'devices', icon: 'shield', title: t('profile.devices'), subtitle: t('profile.devicesUnavailable'), onPress: say('devices', t('profile.devicesUnavailable')) },
  ];

  const render = (row: Row) => (
    <ListItem
      key={row.key}
      icon={row.icon}
      title={row.title}
      // The tapped row answers in place, where the reader is looking.
      subtitle={notice?.key === row.key ? notice.text : row.subtitle}
      onPress={row.onPress}
    />
  );

  return (
    <AppScreen
      scroll
      edges={root ? ['top'] : ['top', 'bottom']}
      header={{ title: t('profile.title'), subtitle: t('profile.subtitle'), back: !root, fallback: '/(app)/more', icon: 'profile' }}
      footer={<AppButton label={t('common.logout')} trailing="›" onPress={logout.request} />}
    >
      <AccountCard />
      <ListGroup>{rows.map(render)}</ListGroup>
      {driverRows.length > 0 ? <ListGroup>{driverRows.map(render)}</ListGroup> : null}
      {logout.error ? <AppText>{logout.error}</AppText> : null}
      {logout.dialog}
    </AppScreen>
  );
}
