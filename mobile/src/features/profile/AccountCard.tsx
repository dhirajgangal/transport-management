import { View } from 'react-native';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/** Initials, name, contact and company, all from the signed-in account. */
export function AccountCard({ onPress }: { onPress?: () => void }) {
  const { colors } = useTheme();
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const contact = user?.mobile ?? user?.email ?? '';
  const card = (
    <AppCard style={{ alignItems: 'center', gap: space.xs, paddingVertical: space.xl }}>
      <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center', marginBottom: space.xs }}>
        <AppText variant="title" style={{ color: colors.primaryText }}>{initials(user?.name)}</AppText>
      </View>
      <AppText variant="title" style={{ alignSelf: 'stretch', textAlign: 'center' }}>{user?.name}</AppText>
      {contact ? <AppText muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{contact}</AppText> : null}
      {active ? <AppText variant="caption" muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{active.company.name}</AppText> : null}
    </AppCard>
  );
  if (!onPress) {
    return card;
  }
  return (
    <AnimatedPressable scale="card" accessibilityLabel={`${user?.name ?? ''} ${contact}`} onPress={onPress}>
      {card}
    </AnimatedPressable>
  );
}

export function initials(name: string | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  const letters = parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '');
  return letters.join('') || '•';
}
