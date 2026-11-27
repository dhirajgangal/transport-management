import { useEffect } from 'react';
import { View } from 'react-native';
import { Redirect } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { BrandMark } from '@/components/BrandMark';
import { LoadingState } from '@/components/LoadingState';
import { useSessionStore } from '@/stores/sessionStore';

export default function Index() {
  const { t } = useTranslation();
  const restore = useSessionStore((state) => state.restore);
  const booting = useSessionStore((state) => state.booting);
  const destination = useSessionStore((state) => state.destination);

  useEffect(() => {
    void restore();
  }, [restore]);

  if (booting) {
    return (
      <AppScreen>
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12 }}>
          <BrandMark size={72} />
          <AppText weight="bold" style={{ fontSize: 32, textAlign: 'center' }}>
            {t('welcome.title')}
          </AppText>
          <AppText muted style={{ textAlign: 'center' }}>{t('welcome.subtitle')}</AppText>
          <AppText style={{ textAlign: 'center' }}>{t('welcome.roles')}</AppText>
          <LoadingState label={t('session.restoring')} />
        </View>
      </AppScreen>
    );
  }

  if (destination === 'home') {
    return <Redirect href="/(app)/home" />;
  }
  if (destination === 'companies') {
    return <Redirect href="/companies" />;
  }
  if (destination === 'expired') {
    return <Redirect href="/expired" />;
  }
  if (destination === 'offline') {
    return <Redirect href="/offline" />;
  }
  if (destination === 'error') {
    return <Redirect href="/error" />;
  }
  if (destination === 'denied') {
    return <Redirect href="/denied" />;
  }
  return <Redirect href="/login" />;
}
