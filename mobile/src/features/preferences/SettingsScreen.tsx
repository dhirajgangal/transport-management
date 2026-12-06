import { useUnreadNotices } from '@/features/support/useUnreadNotices';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { useSessionStore } from '@/stores/sessionStore';
import { usePreferenceStore } from '@/stores/preferenceStore';

const languageNames = { en: 'language.english', hi: 'language.hindi', gu: 'language.gujarati' } as const;
const themeNames = { system: 'theme.system', light: 'theme.light', dark: 'theme.dark' } as const;

export function SettingsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const theme = usePreferenceStore((state) => state.theme);
  const unread = useUnreadNotices();
  // Notices and tickets are the company's, so the server refuses them to a driver.
  const driver = useSessionStore((state) => state.active?.role === 'driver');

  const rows: { key: string; badge?: number; icon: KitIconName; title: string; subtitle: string; onPress?: () => void }[] = [
    { key: 'language', icon: 'language', title: t('profile.language'), subtitle: t(languageNames[locale]), onPress: () => router.push('/language') },
    { key: 'appearance', icon: 'sun-moon', title: t('profile.appearance'), subtitle: t(themeNames[theme]), onPress: () => router.push('/theme') },
    { key: 'notifications', badge: unread, icon: 'notifications', title: t('profile.notifications'), subtitle: driver ? t('devices.officeOnly') : t('saas.inAppOnly'), onPress: driver ? undefined : () => router.push('/(app)/notifications') },
    { key: 'help', icon: 'support', title: t('profile.help'), subtitle: driver ? t('devices.officeOnly') : t('saas.supportSubtitle'), onPress: driver ? undefined : () => router.push('/(app)/support') },
  ];

  return (
    <AppScreen scroll header={{ title: t('settings.title'), subtitle: t('settings.subtitle'), fallback: '/(app)/more', icon: 'settings' }}>
      <ListGroup>
        {rows.map((row) => (
          <ListItem
            key={row.key}
            icon={row.icon}
            badge={row.badge}
            title={row.title}
            subtitle={row.subtitle}
            onPress={row.onPress}
          />
        ))}
      </ListGroup>
    </AppScreen>
  );
}
