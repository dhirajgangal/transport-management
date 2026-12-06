import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { AccountCard } from '@/features/profile/AccountCard';
import { useLogout } from '@/features/profile/useLogout';
import { loadCollection } from '@/features/operations/operationsApi';
import { textOf } from '@/features/operations/contract';
import { valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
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

  const { userId, companyId, role } = useTenantScope();
  const locale = usePreferenceStore((state) => state.locale);
  // The API returns a driver their own record only.
  const own = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'drivers', 'own', role),
    enabled: role === 'driver',
    queryFn: ({ signal }) => loadCollection('/drivers?per_page=1', 'drivers', role, signal),
    retry: false,
  });
  const record = own.data?.items[0] ?? {};
  const type = textOf(record, 'compensation_type');
  const licence = ['licence_number', 'licence_type', 'licence_expires_on'].map((key) => textOf(record, key)).filter(Boolean).join(' • ');

  const driverRows: Row[] = active?.role === 'driver'
    ? [
        { key: 'type', icon: 'driver', title: t('profile.driverType'), subtitle: type ? valueLabel(t, type) : t('profile.notRecorded'), onPress: () => router.push('/(app)/pay') },
        { key: 'licence', icon: 'document', title: t('profile.licence'), subtitle: licence || t('profile.notRecorded'), onPress: () => router.push('/(app)/masters/expirations') },
        { key: 'language', icon: 'language', title: t('profile.language'), subtitle: { en: 'English', hi: 'हिन्दी', gu: 'ગુજરાતી' }[locale], onPress: () => router.push('/(app)/settings') },
        ...(memberships.length > 1
          ? [{ key: 'company', icon: 'company' as const, title: t('profile.switchCompany'), subtitle: t('company.note'), onPress: () => router.push('/companies') }]
          : []),
        { key: 'pay', icon: 'wallet', title: t('pay.mine'), subtitle: t('pay.mineSubtitle'), onPress: () => router.push('/(app)/pay') },
        { key: 'settings', icon: 'settings', title: t('settings.title'), subtitle: t('settings.rowSubtitle'), onPress: () => router.push('/(app)/settings') },
        { key: 'expirations', icon: 'document', title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), onPress: () => router.push('/(app)/masters/expirations') },
        { key: 'offline', icon: 'sync', title: t('offline.title'), subtitle: t('offline.subtitle'), onPress: () => router.push('/(app)/sync') },
      ]
    : [];

  const rows: Row[] = [
    { key: 'personal', icon: 'profile', title: t('profile.personal'), subtitle: t('profile.contact'), onPress: say('personal', [user?.mobile, user?.email].filter(Boolean).join(' · ') || t('profile.contact')) },
    { key: 'password', icon: 'lock', title: t('profile.password'), subtitle: t('password.subtitle'), onPress: () => router.push('/(app)/change-password') },
    { key: 'devices', icon: 'shield', title: t('profile.devices'), subtitle: t('devices.subtitle'), onPress: () => router.push('/(app)/devices') },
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
      footer={<AppButton icon="logout" label={t('common.logout')} trailing="›" onPress={logout.request} />}
    >
      <AccountCard />
      <ListGroup>{rows.map(render)}</ListGroup>
      {driverRows.length > 0 ? <ListGroup>{driverRows.map(render)}</ListGroup> : null}
      {logout.error ? <AppText>{logout.error}</AppText> : null}
      {logout.dialog}
    </AppScreen>
  );
}
