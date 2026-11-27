import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ModuleCard } from '@/components/ModuleCard';
import { SectionHeader } from '@/components/SectionHeader';
import { useSessionStore } from '@/stores/sessionStore';

export function ProfileScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const signOut = useSessionStore((state) => state.signOut);
  const [confirming, setConfirming] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  return (
    <AppScreen scroll edges={['top']}>
      <SectionHeader title={t('profile.title')} subtitle={t('profile.subtitle')} />
      <AppCard style={{ gap: 6 }}>
        <AppText weight="bold" style={{ fontSize: 22 }}>
          {user?.name}
        </AppText>
        <AppText muted>{user?.email ?? user?.mobile ?? ''}</AppText>
        <AppText>{active?.company.name}</AppText>
      </AppCard>
      <View style={{ gap: 12 }}>
        {active?.role !== 'driver' ? (
          <>
            <ModuleCard icon="partner" title={t('masters.partnersTitle')} subtitle={t('masters.partnersSubtitle')} onPress={() => router.push('/(app)/partners')} />
            <ModuleCard icon="vehicles" title={t('masters.typesTitle')} subtitle={t('masters.typesSubtitle')} onPress={() => router.push('/(app)/masters/vehicle-types')} />
            <ModuleCard icon="expense" title={t('masters.categoriesTitle')} subtitle={t('masters.categoriesSubtitle')} onPress={() => router.push('/(app)/masters/expense-categories')} />
            <ModuleCard icon="map" title={t('masters.locationsTitle')} subtitle={t('masters.locationsSubtitle')} onPress={() => router.push('/(app)/masters/locations')} />
            <ModuleCard icon="route" title={t('masters.routesTitle')} subtitle={t('masters.routesSubtitle')} onPress={() => router.push('/(app)/masters/routes')} />
            <ModuleCard icon="expense" title={t('masters.materialsTitle')} subtitle={t('masters.materialsSubtitle')} onPress={() => router.push('/(app)/masters/materials')} />
          </>
        ) : null}
        <ModuleCard icon="document" title={t('masters.expirations')} subtitle={t('masters.expirationsSubtitle')} onPress={() => router.push('/(app)/masters/expirations')} />
        <ModuleCard icon="language" title={t('profile.language')} subtitle={t('language.title')} onPress={() => router.push('/language')} />
        <ModuleCard icon="dark-mode" title={t('profile.appearance')} subtitle={t('profile.appearanceValue')} onPress={() => router.push('/theme')} />
        <ModuleCard icon="lock" title={t('profile.password')} subtitle={t('profile.passwordUnavailable')} onPress={() => setNotice(t('profile.passwordUnavailable'))} />
        <ModuleCard icon="shield" title={t('profile.devices')} subtitle={t('profile.devicesUnavailable')} onPress={() => setNotice(t('profile.devicesUnavailable'))} />
        <ModuleCard icon="notifications" title={t('profile.notifications')} subtitle={t('common.unavailable')} onPress={() => setNotice(t('common.unavailable'))} />
        <ModuleCard icon="support" title={t('profile.help')} subtitle={t('common.unavailable')} onPress={() => setNotice(t('common.unavailable'))} />
        <ModuleCard icon="offline" title={t('offline.title')} subtitle={t('offline.subtitle')} onPress={() => router.push('/offline')} />
        <ModuleCard icon="subscription" title={t('subscription.title')} subtitle={t('subscription.livePayment')} onPress={() => router.push('/subscription')} />
      </View>
      {notice ? <AppText>{notice}</AppText> : null}
      <AppButton label={t('common.logout')} onPress={() => setConfirming(true)} />
      <ConfirmationDialog
        visible={confirming}
        title={t('common.logout')}
        body={t('offline.banner')}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          void signOut().then(() => router.replace('/login'));
        }}
      />
    </AppScreen>
  );
}
