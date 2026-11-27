import { Pressable, View } from 'react-native';

import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function ModuleCard({
  title,
  subtitle,
  icon = 'settings',
  onPress,
}: {
  title: string;
  subtitle: string;
  icon?: KitIconName;
  onPress?: () => void;
}) {
  const { colors } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      style={{
        minHeight: touchTarget,
        backgroundColor: colors.card,
        borderRadius: radius.card,
        borderWidth: 1,
        borderColor: colors.line,
        padding: 16,
        flexDirection: 'row',
        gap: 12,
        alignItems: 'center',
      }}
    >
      <View
        style={{
          width: 48,
          height: 48,
          borderRadius: 14,
          backgroundColor: colors.soft,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <KitIcon name={icon} size={22} color={colors.primary} />
      </View>
      <View style={{ flex: 1, gap: 4 }}>
        <AppText weight="semibold">{title}</AppText>
        <AppText muted>{subtitle}</AppText>
      </View>
    </Pressable>
  );
}
