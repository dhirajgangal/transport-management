import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ModuleCard } from '@/components/ModuleCard';
import { type KitIconName } from '@/components/KitIcon';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export function ProfileScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const memberships = useSessionStore((state) => state.memberships);
  const signOut = useSessionStore((state) => state.signOut);
  const [confirming, setConfirming] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  const rows: { key: string; icon: KitIconName; title: string; subtitle: string; onPress: () => void }[] = [
    { key: 'personal', icon: 'profile', title: t('profile.personal'), subtitle: t('profile.contact'), onPress: () => setNotice(user?.email ?? user?.mobile ?? t('profile.contact')) },
  ];
  if (memberships.length > 1) {
    rows.push({ key: 'company', icon: 'partner', title: t('profile.switchCompany'), subtitle: t('company.note'), onPress: () => router.push('/companies') });
  }
  if (active?.role === 'owner') {
    rows.push({
      key: 'finance',
      icon: 'reports',
      title: t('profile.finance'),
      subtitle: t('home.unavailableTitle'),
      onPress: () => router.push('/(app)/finance'),
    });
  }
  if (active?.role !== 'driver') {
    rows.push(
      { key: 'partners', icon: 'partner', title: t('masters.partnersTitle'), subtitle: t('masters.partnersSubtitle'), onPress: () => router.push('/(app)/partners') },
      { key: 'types', icon: 'vehicles', title: t('masters.typesTitle'), subtitle: t('masters.typesSubtitle'), onPress: () => router.push('/(app)/masters/vehicle-types') },
      { key: 'categories', icon: 'expense', title: t('masters.categoriesTitle'), subtitle: t('masters.categoriesSubtitle'), onPress: () => router.push('/(app)/masters/expense-categories') },
      { key: 'locations', icon: 'map', title: t('masters.locationsTitle'), subtitle: t('masters.locationsSubtitle'), onPress: () => router.push('/(app)/masters/locations') },
      { key: 'routes', icon: 'route', title: t('masters.routesTitle'), subtitle: t('masters.routesSubtitle'), onPress: () => router.push('/(app)/masters/routes') },
      { key: 'materials', icon: 'expense', title: t('masters.materialsTitle'), subtitle: t('masters.materialsSubtitle'), onPress: () => router.push('/(app)/masters/materials') },
    );
  }
  rows.push(
    { key: 'expirations', icon: 'document', title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), onPress: () => router.push('/(app)/masters/expirations') },
    { key: 'language', icon: 'language', title: t('profile.language'), subtitle: t('language.title'), onPress: () => router.push('/language') },
    { key: 'appearance', icon: 'dark-mode', title: t('profile.appearance'), subtitle: t('profile.appearanceValue'), onPress: () => router.push('/theme') },
    { key: 'password', icon: 'lock', title: t('profile.password'), subtitle: t('profile.passwordUnavailable'), onPress: () => setNotice(t('profile.passwordUnavailable')) },
    { key: 'devices', icon: 'shield', title: t('profile.devices'), subtitle: t('profile.devicesUnavailable'), onPress: () => setNotice(t('profile.devicesUnavailable')) },
    { key: 'notifications', icon: 'notifications', title: t('profile.notifications'), subtitle: t('common.unavailable'), onPress: () => setNotice(t('common.unavailable')) },
    { key: 'help', icon: 'support', title: t('profile.help'), subtitle: t('common.unavailable'), onPress: () => setNotice(t('common.unavailable')) },
    { key: 'offline', icon: 'offline', title: t('offline.title'), subtitle: t('offline.subtitle'), onPress: () => router.push('/offline') },
    { key: 'subscription', icon: 'subscription', title: t('subscription.title'), subtitle: t('subscription.livePayment'), onPress: () => router.push('/subscription') },
  );

  return (
    <AppScreen
      scroll
      edges={['top']}
      footer={<AppButton label={t('common.logout')} trailing="›" onPress={() => setConfirming(true)} />}
    >
      <AppHeader title={t('profile.title')} subtitle={t('profile.subtitle')} />
      <AppCard style={{ alignItems: 'center', gap: 8, paddingVertical: 22 }}>
        <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          <AppText weight="bold" style={{ color: colors.primary, fontSize: 22 }}>{initials(user?.name)}</AppText>
        </View>
        <AppText weight="bold" style={{ fontSize: 22 }}>{user?.name}</AppText>
        <AppText muted>{user?.mobile ?? user?.email ?? ''}</AppText>
        {active ? <AppText muted>{active.company.name}</AppText> : null}
      </AppCard>
      <AppCard style={{ padding: 0, overflow: 'hidden' }}>
        {rows.map((row, index) => (
          <View key={row.key} style={{ borderTopWidth: index === 0 ? 0 : 1, borderTopColor: colors.line }}>
            <ModuleCard grouped icon={row.icon} title={row.title} subtitle={row.subtitle} onPress={row.onPress} />
          </View>
        ))}
      </AppCard>
      {notice ? <AppText>{notice}</AppText> : null}
      <ConfirmationDialog
        visible={confirming}
        title={t('common.logout')}
        body={t('offline.banner')}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          void signOut()
            .then(() => router.replace('/login'))
            .catch(() => setNotice(t('error.body')));
        }}
      />
    </AppScreen>
  );
}

function initials(name: string | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  const letters = parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '');
  return letters.join('') || '•';
}
