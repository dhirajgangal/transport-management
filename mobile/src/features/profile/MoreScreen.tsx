import { useUnreadNotices } from '@/features/support/useUnreadNotices';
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

type Row = { key: string; badge?: number; icon: KitIconName; title: string; subtitle: string; onPress: () => void };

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
  const unread = useUnreadNotices();

  const daily: Row[] = [
    { key: 'trips', icon: 'trip', title: t('modules.trips'), subtitle: t('more.tripsHint'), onPress: () => router.push('/(app)/trips') },
    { key: 'diesel', icon: 'diesel', title: t('modules.diesel'), subtitle: t('more.dieselHint'), onPress: () => router.push('/(app)/diesel') },
    { key: 'expenses', icon: 'expense', title: t('modules.expenses'), subtitle: t('more.expensesHint'), onPress: () => router.push('/(app)/expenses') },
  ];
  const business: Row[] = [
    { key: 'drivers', icon: 'driver', title: t('masters.driversTitle'), subtitle: t('masters.driversSubtitle'), onPress: () => router.push('/(app)/drivers') },
    { key: 'parties', icon: 'party-ledger', title: t('masters.partiesTitle'), subtitle: t('masters.partiesSubtitle'), onPress: () => router.push('/(app)/parties') },
    { key: 'pumps', icon: 'pump-ledger', title: t('masters.pumpsTitle'), subtitle: t('masters.pumpsSubtitle'), onPress: () => router.push('/(app)/fuel') },
    { key: 'partners', icon: 'partner', title: t('masters.partnersTitle'), subtitle: t('masters.partnersSubtitle'), onPress: () => router.push('/(app)/partners') },
    { key: 'masters', icon: 'dashboard', title: t('more.masters'), subtitle: t('more.mastersSubtitle'), onPress: () => router.push('/(app)/masters') },
    { key: 'expirations', icon: 'document', title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), onPress: () => router.push('/(app)/masters/expirations') },
  ];
  if (active?.permissions.includes('company.team.read')) {
    business.push({ key: 'team', icon: 'team', title: t('team.title'), subtitle: t('team.subtitle'), onPress: () => router.push('/(app)/team') });
  }
  if (active?.permissions.includes('company.activity.read')) {
    business.push({ key: 'activity', icon: 'document', title: t('activity.title'), subtitle: t('activity.subtitle'), onPress: () => router.push('/(app)/activity' as Parameters<typeof router.push>[0]) });
  }
  const account: Row[] = [
    { key: 'profile', icon: 'profile', title: t('profile.title'), subtitle: t('profile.contact'), onPress: () => router.push('/(app)/profile') },
    { key: 'settings', icon: 'settings', title: t('settings.title'), subtitle: t('settings.rowSubtitle'), onPress: () => router.push('/(app)/settings') },
  ];
  account.push({ key: 'invitations', icon: 'add', title: t('team.invitations'), subtitle: t('team.invitationsSubtitle'), onPress: () => router.push('/invitations') });
  if (memberships.length > 1) {
    account.push({ key: 'company', icon: 'company', title: t('profile.switchCompany'), subtitle: t('company.note'), onPress: () => router.push('/companies') });
  }
  const permissions = active?.permissions ?? [];
  if (permissions.some((p) => p === 'gps.read' || p === 'gps.track' || p === 'gps.manage')) {
    account.push({ key: 'tracking', icon: 'tracking', title: t(permissions.includes('gps.read') ? 'track.fleetTitle' : 'track.sharingTitle'), subtitle: t(permissions.includes('gps.read') ? 'track.fleetSubtitle' : 'track.sharingSubtitle'), onPress: () => router.push('/(app)/tracking') });
  }
  account.push(
    { key: 'offline', icon: 'sync', title: t('offline.title'), subtitle: t('offline.subtitle'), onPress: () => router.push('/(app)/sync') },
    { key: 'subscription', icon: 'subscription', title: t('subscription.title'), subtitle: t('subscription.subtitle'), onPress: () => router.push('/subscription') },
    { key: 'support', icon: 'support', title: t('saas.support'), subtitle: t('saas.supportSubtitle'), onPress: () => router.push('/(app)/support') },
    { key: 'notifications', badge: unread, icon: 'notifications', title: t('saas.notifications'), subtitle: t('saas.inAppOnly'), onPress: () => router.push('/(app)/notifications') },
  );
  const render = (row: Row) => <ListItem key={row.key} icon={row.icon} badge={row.badge} title={row.title} subtitle={row.subtitle} onPress={row.onPress} />;

  return (
    <AppScreen scroll edges={['top']} header={{ title: t('more.title'), subtitle: active?.company.name, back: false, icon: 'dashboard' }}>
      <AccountCard onPress={() => router.push('/(app)/profile')} />
      <SectionHeader title={t('more.daily')} />
      <ListGroup>{daily.map(render)}</ListGroup>
      <SectionHeader title={t('more.business')} />
      <ListGroup>{business.map(render)}</ListGroup>
      <SectionHeader title={t('more.account')} />
      <ListGroup>{account.map(render)}</ListGroup>
      <AppButton icon="logout" label={t('common.logout')} variant="secondary" onPress={logout.request} />
      {logout.error ? <AppText>{logout.error}</AppText> : null}
      {logout.dialog}
    </AppScreen>
  );
}
