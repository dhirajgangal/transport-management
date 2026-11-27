import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppHeader } from '@/components/AppHeader';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export function CompanySelectScreen() {
  const { t } = useTranslation();
  const router = useRouter();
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
        router.replace(destination === 'denied' ? '/denied' : '/(app)/home');
      })
      .catch(() => {
        setPending(false);
      });
  };

  return (
    <AppScreen
      scroll
      footer={
        <View style={{ gap: 12 }}>
          <AppButton label={t('common.continue')} trailing="›" disabled={selected === null || pending} onPress={confirm} />
          <AppText muted style={{ textAlign: 'center', fontSize: 11 }}>{t('footer')}</AppText>
        </View>
      }
    >
      <AppHeader title={t('company.title')} subtitle={t('company.subtitle')} />
      {memberships.length === 0 ? <AppText>{t('company.empty')}</AppText> : null}
      {memberships.length > 0 ? (
        <AppCard style={{ padding: 0, overflow: 'hidden' }}>
          {memberships.map((membership, index) => {
            const chosen = selected === membership.company.id;
            return (
              <Pressable
                key={membership.id}
                accessibilityRole="button"
                accessibilityState={{ selected: chosen }}
                onPress={() => setSelected(membership.company.id)}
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
                  <KitIcon name={iconFor(membership.role)} size={18} color={colors.primary} />
                </View>
                <View style={{ flex: 1, gap: 2 }}>
                  <AppText weight="semibold">{membership.company.name}</AppText>
                  <AppText muted style={{ fontSize: 13 }}>{labelFor(membership.role, t)}</AppText>
                </View>
                {chosen ? <AppText weight="bold" style={{ color: colors.primary }}>✓</AppText> : null}
              </Pressable>
            );
          })}
        </AppCard>
      ) : null}
      <View style={{ backgroundColor: colors.soft, borderRadius: 14, padding: 14 }}>
        <AppText style={{ color: colors.primaryText }}>{t('company.note')}</AppText>
      </View>
    </AppScreen>
  );
}

function iconFor(role: string): KitIconName {
  if (role === 'driver') {
    return 'driver';
  }
  if (role === 'office_staff') {
    return 'partner';
  }
  return 'truck';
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
