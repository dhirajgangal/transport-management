import { View } from 'react-native';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { space, touchTarget } from '@/theme/tokens';

export function SectionHeader({
  title,
  subtitle,
  action,
}: {
  title: string;
  subtitle?: string;
  action?: { label: string; onPress: () => void };
}) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm }}>
      <View style={{ flex: 1 }}>
        <AppText variant="heading" accessibilityRole="header">{title}</AppText>
        {subtitle ? <AppText variant="caption" muted>{subtitle}</AppText> : null}
      </View>
      {action ? (
        <AnimatedPressable accessibilityRole="button" onPress={action.onPress} hitSlop={8} style={{ minHeight: touchTarget, justifyContent: 'center', paddingLeft: space.md }}>
          <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>{action.label}</AppText>
        </AnimatedPressable>
      ) : null}
    </View>
  );
}
