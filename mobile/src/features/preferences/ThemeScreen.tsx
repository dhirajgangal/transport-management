import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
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
    <AppScreen scroll>
      <AppHeader title={t('theme.title')} subtitle={t('theme.subtitle')} />
      <View style={{ gap: 12 }}>
        {options.map((option) => (
          <AppButton
            key={option.id}
            label={t(option.label)}
            variant={theme === option.id ? 'primary' : 'secondary'}
            onPress={() => {
              void setTheme(secureStore, option.id).then(() => {
                if (signedIn) {
                  void syncPreference({ preferred_theme: option.id });
                }
              });
            }}
          />
        ))}
      </View>
    </AppScreen>
  );
}
