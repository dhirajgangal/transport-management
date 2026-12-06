import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';
import { type ThemePreference } from '@/theme/tokens';

const options = [
  { id: 'system', icon: 'sun-moon', label: 'theme.system', hint: 'theme.systemHint' },
  { id: 'light', icon: 'sun', label: 'theme.light', hint: 'theme.lightHint' },
  { id: 'dark', icon: 'moon', label: 'theme.dark', hint: 'theme.darkHint' },
] as const satisfies readonly { id: ThemePreference; icon: KitIconName; label: string; hint: string }[];

export function ThemeScreen() {
  const { t } = useTranslation();
  const theme = usePreferenceStore((state) => state.theme);
  const setTheme = usePreferenceStore((state) => state.setTheme);
  const signedIn = useSessionStore((state) => state.user !== null);

  return (
    <AppScreen scroll header={{ title: t('theme.title'), subtitle: t('theme.subtitle'), icon: 'sun-moon' }}>
      <View accessibilityRole="radiogroup">
        <ListGroup>
          {options.map((option) => (
            <ListItem
              key={option.id}
              radio
              icon={option.icon}
              title={t(option.label)}
              subtitle={t(option.hint)}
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
      </View>
    </AppScreen>
  );
}
