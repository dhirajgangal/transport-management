import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import type { LocaleCode } from '@/i18n/resources';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

const options: { id: LocaleCode; label: 'language.gujarati' | 'language.hindi' | 'language.english'; english: string }[] = [
  { id: 'gu', label: 'language.gujarati', english: 'Gujarati' },
  { id: 'hi', label: 'language.hindi', english: 'Hindi' },
  { id: 'en', label: 'language.english', english: 'English' },
];

export function LanguageScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const setLocale = usePreferenceStore((state) => state.setLocale);
  const signedIn = useSessionStore((state) => state.user !== null);
  const [draft, setDraft] = useState<LocaleCode>(locale);

  return (
    <AppScreen
      scroll
      footer={
        <View style={{ gap: 12 }}>
          <AppButton
            label={t('language.continue')}
            trailing="›"
            onPress={() => {
              void setLocale(secureStore, draft).then(() => {
                if (signedIn) {
                  void syncPreference({ locale: draft });
                }
              });
            }}
          />
          <AppText muted style={{ textAlign: 'center', fontSize: 11 }}>{t('footer')}</AppText>
        </View>
      }
    >
      <AppHeader title={t('language.title')} subtitle={t('language.subtitle')} />
      <AppCard style={{ padding: 0, overflow: 'hidden' }}>
        {options.map((option, index) => {
          const chosen = draft === option.id;
          return (
            <Pressable
              key={option.id}
              accessibilityRole="button"
              accessibilityState={{ selected: chosen }}
              onPress={() => setDraft(option.id)}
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
                <KitIcon name="language" size={18} color={colors.primary} />
              </View>
              <View style={{ flex: 1, gap: 2 }}>
                <AppText weight="semibold">{t(option.label)}</AppText>
                <AppText muted style={{ fontSize: 13 }}>{option.english}</AppText>
              </View>
              {chosen ? <AppText weight="bold" style={{ color: colors.primary }}>✓</AppText> : null}
            </Pressable>
          );
        })}
      </AppCard>
    </AppScreen>
  );
}
