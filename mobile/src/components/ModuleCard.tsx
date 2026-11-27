import { Pressable, View } from 'react-native';

import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function ModuleCard({
  title,
  subtitle,
  icon = 'settings',
  grouped = false,
  onPress,
}: {
  title: string;
  subtitle: string;
  icon?: KitIconName;
  grouped?: boolean;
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
        borderRadius: grouped ? 0 : radius.card,
        borderWidth: grouped ? 0 : 1,
        borderColor: colors.line,
        paddingHorizontal: 14,
        paddingVertical: 12,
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
      <View style={{ flex: 1, gap: 2 }}>
        <AppText weight="semibold">{title}</AppText>
        <AppText muted style={{ fontSize: 13 }}>{subtitle}</AppText>
      </View>
      <AppText weight="semibold" style={{ color: colors.muted }}>{'›'}</AppText>
    </Pressable>
  );
}
