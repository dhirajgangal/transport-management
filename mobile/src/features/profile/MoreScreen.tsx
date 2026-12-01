import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { AccountCard } from '@/features/profile/AccountCard';
import { ProfileScreen } from '@/features/profile/ProfileScreen';
import { useLogout } from '@/features/profile/useLogout';
import { useSessionStore } from '@/stores/sessionStore';

type Row = { key: string; icon: KitIconName; title: string; subtitle: string; onPress: () => void };

/** The last tab. Owners and staff get a short hub; a driver gets their profile. */
export function MoreScreen() {
  const active = useSessionStore((state) => state.active);
  return active?.role === 'driver' ? <ProfileScreen root /> : <MoreHub />;
}

function MoreHub() {
  const { t } = useTranslation();
  const router = useRouter();
  const active = useSessionStore((state) => state.active);
  const memberships = useSessionStore((state) => state.memberships);
  const logout = useLogout();

  const business: Row[] = [
    { key: 'partners', icon: 'partner', title: t('masters.partnersTitle'), subtitle: t('masters.partnersSubtitle'), onPress: () => router.push('/(app)/partners') },
    { key: 'masters', icon: 'settings', title: t('more.masters'), subtitle: t('more.mastersSubtitle'), onPress: () => router.push('/(app)/masters') },
    { key: 'expirations', icon: 'document', title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), onPress: () => router.push('/(app)/masters/expirations') },
  ];
  const account: Row[] = [
    { key: 'profile', icon: 'profile', title: t('profile.title'), subtitle: t('profile.contact'), onPress: () => router.push('/(app)/profile') },
    { key: 'settings', icon: 'language', title: t('settings.title'), subtitle: t('settings.rowSubtitle'), onPress: () => router.push('/(app)/settings') },
  ];
  if (memberships.length > 1) {
    account.push({ key: 'company', icon: 'partner', title: t('profile.switchCompany'), subtitle: t('company.note'), onPress: () => router.push('/companies') });
  }
  account.push(
    { key: 'offline', icon: 'offline', title: t('offline.title'), subtitle: t('offline.subtitle'), onPress: () => router.push('/offline') },
    { key: 'subscription', icon: 'subscription', title: t('subscription.title'), subtitle: t('subscription.livePayment'), onPress: () => router.push('/subscription') },
  );
  const render = (row: Row) => <ListItem key={row.key} icon={row.icon} title={row.title} subtitle={row.subtitle} onPress={row.onPress} />;

  return (
    <AppScreen scroll edges={['top']} header={{ title: t('more.title'), subtitle: active?.company.name, back: false, icon: 'settings' }}>
      <AccountCard onPress={() => router.push('/(app)/profile')} />
      <SectionHeader title={t('more.business')} />
      <ListGroup>{business.map(render)}</ListGroup>
      <SectionHeader title={t('more.account')} />
      <ListGroup>{account.map(render)}</ListGroup>
      <AppButton label={t('common.logout')} variant="secondary" onPress={logout.request} />
      {logout.error ? <AppText>{logout.error}</AppText> : null}
      {logout.dialog}
    </AppScreen>
  );
}
