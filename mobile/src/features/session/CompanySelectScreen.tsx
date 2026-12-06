import { useState } from 'react';
import { View } from 'react-native';
import { useCanGoBack, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { openFreshHome } from '@/navigation/reset';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

export function CompanySelectScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const canGoBack = useCanGoBack();
  const { colors } = useTheme();
  const memberships = useSessionStore((state) => state.memberships);
  const active = useSessionStore((state) => state.active);
  const chooseCompany = useSessionStore((state) => state.chooseCompany);
  const [selected, setSelected] = useState<number | null>(active?.company.id ?? memberships[0]?.company.id ?? null);
  const [pending, setPending] = useState(false);

  const confirm = () => {
    if (selected === null || pending) {
      return;
    }
    setPending(true);
    void chooseCompany(selected)
      .then(() => {
        const destination = useSessionStore.getState().destination;
        if (destination === 'denied') {
          router.replace('/denied');
          return;
        }
        openFreshHome(router);
      })
      .catch(() => {
        setPending(false);
      });
  };

  return (
    <AppScreen
      scroll
      header={{ title: t('company.title'), subtitle: t('company.subtitle'), back: canGoBack && active !== null }}
      footer={<AppButton label={t('common.continue')} trailing="›" loading={pending} disabled={selected === null} onPress={confirm} />}
    >
      {memberships.length === 0 ? <AppText>{t('company.empty')}</AppText> : null}
      {memberships.length > 0 ? (
        <ListGroup>
          {memberships.map((membership) => (
            <ListItem
              key={membership.id}
              icon={iconFor(membership.role)}
              title={membership.company.name}
              subtitle={labelFor(membership.role, t)}
              selected={selected === membership.company.id}
              onPress={() => setSelected(membership.company.id)}
            />
          ))}
        </ListGroup>
      ) : null}
      <AppButton label={t('team.invitations')} variant="secondary" onPress={() => router.push('/invitations')} />
      <View style={{ backgroundColor: colors.soft, borderRadius: radius.tile, padding: space.md }}>
        <AppText variant="caption" style={{ color: colors.primaryText }}>{t('company.note')}</AppText>
      </View>
    </AppScreen>
  );
}

function iconFor(role: string): KitIconName {
  if (role === 'driver') {
    return 'driver';
  }
  if (role === 'office_staff') {
    return 'profile';
  }
  return 'company';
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
