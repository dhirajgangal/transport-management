import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { ListGroup, ListItem } from '@/components/ListItem';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';
import type { ThemePreference } from '@/theme/tokens';

const options: { id: ThemePreference; label: 'theme.system' | 'theme.light' | 'theme.dark' }[] = [
  { id: 'system', label: 'theme.system' },
  { id: 'light', label: 'theme.light' },
  { id: 'dark', label: 'theme.dark' },
];

export function ThemeScreen() {
  const { t } = useTranslation();
  const theme = usePreferenceStore((state) => state.theme);
  const setTheme = usePreferenceStore((state) => state.setTheme);
  const signedIn = useSessionStore((state) => state.user !== null);

  return (
    <AppScreen scroll header={{ title: t('theme.title'), subtitle: t('theme.subtitle'), icon: 'dark-mode' }}>
      <ListGroup>
        {options.map((option) => (
          <ListItem
            key={option.id}
            icon="dark-mode"
            title={t(option.label)}
            selected={theme === option.id}
            onPress={() => {
              void setTheme(secureStore, option.id).then(() => {
                if (signedIn) {
                  void syncPreference({ preferred_theme: option.id });
                }
              });
            }}
          />
        ))}
      </ListGroup>
    </AppScreen>
  );
}
