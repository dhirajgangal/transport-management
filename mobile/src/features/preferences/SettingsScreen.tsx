import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { usePreferenceStore } from '@/stores/preferenceStore';

const languageNames = { en: 'language.english', hi: 'language.hindi', gu: 'language.gujarati' } as const;
const themeNames = { system: 'theme.system', light: 'theme.light', dark: 'theme.dark' } as const;

export function SettingsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const theme = usePreferenceStore((state) => state.theme);
  const [notice, setNotice] = useState<string | null>(null);

  const rows: { key: string; icon: KitIconName; title: string; subtitle: string; onPress: () => void }[] = [
    { key: 'language', icon: 'language', title: t('profile.language'), subtitle: t(languageNames[locale]), onPress: () => router.push('/language') },
    { key: 'appearance', icon: 'dark-mode', title: t('profile.appearance'), subtitle: t(themeNames[theme]), onPress: () => router.push('/theme') },
    { key: 'notifications', icon: 'notifications', title: t('profile.notifications'), subtitle: t('common.unavailable'), onPress: () => setNotice('notifications') },
    { key: 'help', icon: 'support', title: t('profile.help'), subtitle: t('common.unavailable'), onPress: () => setNotice('help') },
  ];

  return (
    <AppScreen scroll header={{ title: t('settings.title'), subtitle: t('settings.subtitle'), fallback: '/(app)/more', icon: 'settings' }}>
      <ListGroup>
        {rows.map((row) => (
          <ListItem
            key={row.key}
            icon={row.icon}
            title={row.title}
            subtitle={row.subtitle}
            detail={notice === row.key ? t('common.unavailable') : undefined}
            onPress={row.onPress}
          />
        ))}
      </ListGroup>
    </AppScreen>
  );
}
