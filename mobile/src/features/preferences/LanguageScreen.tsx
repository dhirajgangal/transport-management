import { useState } from 'react';
import { View } from 'react-native';
import { Image } from 'expo-image';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { ListGroup, ListItem } from '@/components/ListItem';
import type { LocaleCode } from '@/i18n/resources';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';

const globe = require('../../../assets/kit/language-globe.png') as number;

const options: { id: LocaleCode; label: 'language.gujarati' | 'language.hindi' | 'language.english'; english: string }[] = [
  { id: 'gu', label: 'language.gujarati', english: 'Gujarati' },
  { id: 'hi', label: 'language.hindi', english: 'Hindi' },
  { id: 'en', label: 'language.english', english: 'English' },
];

export function LanguageScreen() {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const setLocale = usePreferenceStore((state) => state.setLocale);
  const signedIn = useSessionStore((state) => state.user !== null);
  const [draft, setDraft] = useState<LocaleCode>(locale);

  return (
    <AppScreen
      scroll
      header={{ title: t('language.title'), subtitle: t('language.subtitle'), icon: 'language' }}
      footer={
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
      }
    >
      <View style={{ alignItems: 'center' }}>
        <Image source={globe} contentFit="contain" accessible={false} style={{ width: 180, height: 120 }} />
      </View>
      <ListGroup>
        {options.map((option) => (
          <ListItem
            key={option.id}
            icon="language"
            title={t(option.label)}
            subtitle={option.english}
            selected={draft === option.id}
            onPress={() => setDraft(option.id)}
          />
        ))}
      </ListGroup>
    </AppScreen>
  );
}
