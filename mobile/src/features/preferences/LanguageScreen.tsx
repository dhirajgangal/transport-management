import { useState } from 'react';
import { View } from 'react-native';
import { useCanGoBack, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { Illustration } from '@/components/Illustration';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { Backdrop } from '@/components/Backdrop';
import { ListGroup, ListItem } from '@/components/ListItem';
import type { LocaleCode } from '@/i18n/resources';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { syncPreference, useSessionStore } from '@/stores/sessionStore';

const options: { id: LocaleCode; label: 'language.gujarati' | 'language.hindi' | 'language.english'; english: string }[] = [
  { id: 'gu', label: 'language.gujarati', english: 'Gujarati' },
  { id: 'hi', label: 'language.hindi', english: 'Hindi' },
  { id: 'en', label: 'language.english', english: 'English' },
];

export function LanguageScreen() {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const chooseLocale = usePreferenceStore((state) => state.chooseLocale);
  const signedIn = useSessionStore((state) => state.user !== null);
  const [draft, setDraft] = useState<LocaleCode>(locale);
  const router = useRouter();
  const canGoBack = useCanGoBack();

  return (
    <AppScreen
      scroll
      center
      header={{ title: t('language.title'), subtitle: t('language.subtitle'), icon: 'language', back: canGoBack }}
      footer={
        <AppButton
          label={t('language.continue')}
          trailing="›"
          onPress={() => {
            void chooseLocale(secureStore, draft).then(() => {
              if (signedIn) {
                void syncPreference({ locale: draft });
                return;
              }
              // Opened from the role or sign-in screen: go back there. Otherwise carry on to roles.
              if (router.canGoBack()) router.back();
              else router.replace('/role');
            });
          }}
        />
      }
    >
      {signedIn ? null : <Backdrop />}
      <View style={{ alignItems: 'center' }}>
        <Illustration scene="language" size={signedIn ? 'card' : 'lead'} />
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
