import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { StatusBadge } from '@/components/StatusBadge';
import type { LocaleCode } from '@/i18n/resources';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';

const options: { id: LocaleCode; label: 'language.gujarati' | 'language.hindi' | 'language.english' }[] = [
  { id: 'gu', label: 'language.gujarati' },
  { id: 'hi', label: 'language.hindi' },
  { id: 'en', label: 'language.english' },
];

export function LanguageScreen() {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const setLocale = usePreferenceStore((state) => state.setLocale);
  const signedIn = useSessionStore((state) => state.user !== null);

  return (
    <AppScreen scroll>
      <AppHeader title={t('language.title')} subtitle={t('language.subtitle')} />
      <View style={{ gap: 12 }}>
        {options.map((option) => (
          <View key={option.id} style={{ gap: 8 }}>
            <StatusBadge label={t(option.label)} tone={locale === option.id ? 'success' : 'neutral'} />
            <AppButton
              label={t('language.continue')}
              variant={locale === option.id ? 'primary' : 'secondary'}
              onPress={() => {
                void setLocale(secureStore, option.id).then(() => {
                  if (signedIn) {
                    void syncPreference({ locale: option.id });
                  }
                });
              }}
            />
          </View>
        ))}
      </View>
    </AppScreen>
  );
}
