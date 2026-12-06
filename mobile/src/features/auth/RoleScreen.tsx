import { useState } from 'react';
import { View } from 'react-native';
import { Redirect, useCanGoBack, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import Animated, { FadeInDown, ReduceMotion } from 'react-native-reanimated';

import type { Spot } from '@/components/art/spots';
import { Illustration } from '@/components/Illustration';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { Backdrop } from '@/components/Backdrop';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { secureStore } from '@/security/secureStore';
import { onboardingRoles, usePreferenceStore, type OnboardingRole } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';
import { space } from '@/theme/tokens';

const cards = {
  owner: { art: 'owner', hint: 'start.ownerHint' },
  office_staff: { art: 'officeStaff', hint: 'start.officeHint' },
  driver: { art: 'driver', hint: 'start.driverHint' },
} as const satisfies Record<OnboardingRole, { art: Spot; hint: string }>;

export function RoleScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const canGoBack = useCanGoBack();
  const saved = usePreferenceStore((state) => state.role);
  const setRole = usePreferenceStore((state) => state.setRole);
  const signedIn = useSessionStore((state) => state.user !== null);
  const [draft, setDraft] = useState<OnboardingRole | null>(saved);

  // The server decides the role of a signed-in person; there is nothing to choose.
  if (signedIn) return <Redirect href="/" />;

  return (
    <AppScreen
      header={{ title: t('start.roleTitle'), subtitle: t('start.roleSubtitle'), back: canGoBack, icon: 'team' }}
      padded={false}
      scroll
      footer={
        <AppButton
          label={t('language.continue')}
          trailing="›"
          disabled={draft === null}
          onPress={() => {
            // A failed write only means the question is asked again next time.
            if (!draft) return;
            // Pushed, so Back returns here. Only an owner is offered the choice of registering.
            void setRole(secureStore, draft)
              .catch(() => undefined)
              .then(() => router.push(draft === 'owner' ? '/welcome' : '/login'));
          }}
        />
      }
    >
      <View style={{ flexGrow: 1, justifyContent: 'center', padding: space.lg, gap: space.md }}>
        <Backdrop />
        <Illustration scene="role" size="card" />
        {onboardingRoles.map((role, index) => (
          <Animated.View key={role} entering={FadeInDown.delay(index * 70).duration(240).reduceMotion(ReduceMotion.System)}>
            <ListGroup>
              <ListItem art={cards[role].art} title={t(`team.role_${role}`)} subtitle={t(cards[role].hint)} selected={draft === role} onPress={() => setDraft(role)} />
            </ListGroup>
          </Animated.View>
        ))}
        <InfoNote text={t('start.accessNote')} />
        <ListGroup>
          <ListItem icon="language" title={t('start.changeLanguage')} onPress={() => router.push('/language')} />
        </ListGroup>
      </View>
    </AppScreen>
  );
}
