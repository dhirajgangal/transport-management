import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import type { ThemePreference } from '@/theme/tokens';

const options: { id: ThemePreference; label: 'theme.system' | 'theme.light' | 'theme.dark' }[] = [
  { id: 'system', label: 'theme.system' },
  { id: 'light', label: 'theme.light' },
  { id: 'dark', label: 'theme.dark' },
];

export function ThemeScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const theme = usePreferenceStore((state) => state.theme);
  const setTheme = usePreferenceStore((state) => state.setTheme);
  const signedIn = useSessionStore((state) => state.user !== null);

  return (
    <AppScreen scroll>
      <AppHeader title={t('theme.title')} subtitle={t('theme.subtitle')} />
      <AppCard style={{ padding: 0, overflow: 'hidden' }}>
        {options.map((option, index) => {
          const chosen = theme === option.id;
          return (
            <Pressable
              key={option.id}
              accessibilityRole="button"
              accessibilityState={{ selected: chosen }}
              onPress={() => {
                void setTheme(secureStore, option.id).then(() => {
                  if (signedIn) {
                    void syncPreference({ preferred_theme: option.id });
                  }
                });
              }}
              style={{
                minHeight: 64,
                paddingHorizontal: 14,
                paddingVertical: 12,
                flexDirection: 'row',
                alignItems: 'center',
                gap: 12,
                borderTopWidth: index === 0 ? 0 : 1,
                borderTopColor: colors.line,
              }}
            >
              <View style={{ width: 42, height: 42, borderRadius: 14, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
                <KitIcon name="dark-mode" size={18} color={colors.primary} />
              </View>
              <View style={{ flex: 1 }}>
                <AppText weight="semibold">{t(option.label)}</AppText>
              </View>
              {chosen ? <AppText weight="bold" style={{ color: colors.primary }}>✓</AppText> : null}
            </Pressable>
          );
        })}
      </AppCard>
    </AppScreen>
  );
}
