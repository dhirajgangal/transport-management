import { useState } from 'react';
import { View } from 'react-native';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { InfoNote } from '@/components/InfoNote';
import { INTRO_KEY } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

const slides = [
  { title: 'welcome.title', body: 'welcome.subtitle', image: require('../../../assets/kit/highway-truck.png') as number },
  { title: 'welcome.offlineTitle', body: 'welcome.offlineBody', image: require('../../../assets/kit/truck.webp') as number },
  { title: 'welcome.tripsTitle', body: 'welcome.tripsBody', image: require('../../../assets/kit/trip.webp') as number },
] as const;

/** The three introduction pages shown once, before the first sign-in on a device. */
export function WelcomeScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const [index, setIndex] = useState(0);
  const slide = slides[index];
  const last = index === slides.length - 1;
  const finish = () => {
    // A failed write only means the introduction is offered again.
    void secureStore.set(INTRO_KEY, '1').catch(() => undefined).finally(() => router.replace('/login'));
  };

  return (
    <AppScreen
      scroll
      footer={
        <View style={{ gap: space.sm }}>
          <AppButton label={t(index === 0 ? 'welcome.start' : 'welcome.next')} trailing="›" onPress={() => (last ? finish() : setIndex(index + 1))} />
          {index > 0 ? <AppButton label={t('common.back')} variant="secondary" onPress={() => setIndex(index - 1)} /> : null}
          {last ? null : <AppButton label={t('welcome.skip')} variant="ghost" onPress={finish} />}
        </View>
      }
    >
      <Image source={slide.image} contentFit="contain" accessible={false} style={{ width: '100%', height: 220, borderRadius: radius.card, backgroundColor: colors.soft }} />
      <View style={{ flexDirection: 'row', justifyContent: 'center', gap: space.xs }}>
        {slides.map((item, at) => (
          <View key={item.title} style={{ width: at === index ? 20 : 6, height: 6, borderRadius: 3, backgroundColor: at === index ? colors.primaryText : colors.line }} />
        ))}
      </View>
      <AppText variant="title" accessibilityRole="header" style={{ textAlign: 'center' }}>{t(slide.title)}</AppText>
      <AppText muted style={{ textAlign: 'center' }}>{t(slide.body)}</AppText>
      <InfoNote text={t('welcome.roles')} />
    </AppScreen>
  );
}
