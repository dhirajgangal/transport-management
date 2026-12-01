import { View } from 'react-native';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

export function EmptyState({
  title,
  body,
  icon = 'document',
  action,
}: {
  title: string;
  body: string;
  icon?: KitIconName;
  action?: { label: string; onPress: () => void };
}) {
  const { colors } = useTheme();
  return (
    <AppCard style={{ alignItems: 'center', gap: space.sm, paddingVertical: space.xxl }}>
      <View style={{ width: 56, height: 56, borderRadius: radius.card, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
        <KitIcon name={icon} size={24} color={colors.primaryText} />
      </View>
      <AppText variant="heading" style={{ alignSelf: 'stretch', textAlign: 'center' }}>{title}</AppText>
      <AppText muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{body}</AppText>
      {action ? <AppButton label={action.label} variant="secondary" onPress={action.onPress} style={{ alignSelf: 'stretch', marginTop: space.sm }} /> : null}
    </AppCard>
  );
}
