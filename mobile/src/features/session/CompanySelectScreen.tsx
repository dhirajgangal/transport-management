import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { StatusBadge } from '@/components/StatusBadge';
import { useSessionStore } from '@/stores/sessionStore';

export function CompanySelectScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const memberships = useSessionStore((state) => state.memberships);
  const chooseCompany = useSessionStore((state) => state.chooseCompany);
  const [pending, setPending] = useState<number | null>(null);

  return (
    <AppScreen scroll>
      <AppHeader title={t('company.title')} subtitle={t('company.subtitle')} />
      {memberships.length === 0 ? <AppText>{t('company.empty')}</AppText> : null}
      <View style={{ gap: 12 }}>
        {memberships.map((membership) => (
          <AppCard key={membership.id} style={{ gap: 8 }}>
            <AppText weight="bold">{membership.company.name}</AppText>
            <StatusBadge label={labelFor(membership.role, t)} />
            <AppButton
              label={t('common.continue')}
              disabled={pending === membership.company.id}
              onPress={() => {
                setPending(membership.company.id);
                void chooseCompany(membership.company.id).then(() => {
                  const destination = useSessionStore.getState().destination;
                  router.replace(destination === 'denied' ? '/denied' : '/(app)/home');
                });
              }}
            />
          </AppCard>
        ))}
      </View>
      <AppText muted>{t('company.note')}</AppText>
    </AppScreen>
  );
}

function labelFor(role: string, t: (key: 'company.owner' | 'company.staff' | 'company.driver' | 'company.unknown') => string): string {
  if (role === 'owner') {
    return t('company.owner');
  }
  if (role === 'office_staff') {
    return t('company.staff');
  }
  if (role === 'driver') {
    return t('company.driver');
  }
  return t('company.unknown');
}
