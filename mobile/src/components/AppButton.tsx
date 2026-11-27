import { Pressable, type PressableProps, type StyleProp, type ViewStyle } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function AppButton({
  label,
  variant = 'primary',
  trailing,
  style,
  disabled,
  ...props
}: PressableProps & { label: string; variant?: 'primary' | 'secondary'; trailing?: string }) {
  const { colors } = useTheme();
  const buttonStyle: StyleProp<ViewStyle> = [
    {
      position: 'relative',
      minHeight: touchTarget,
      borderRadius: radius.button,
      alignItems: 'center',
      justifyContent: 'center',
      paddingHorizontal: 16,
      backgroundColor: variant === 'primary' ? colors.primary : colors.card,
      borderWidth: variant === 'secondary' ? 1 : 0,
      borderColor: colors.line,
      opacity: disabled ? 0.5 : 1,
    },
    style as StyleProp<ViewStyle>,
  ];
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled}
      style={buttonStyle}
      {...props}
    >
      <AppText weight="semibold" style={{ color: variant === 'primary' ? colors.onPrimary : colors.primary }}>
        {label}
      </AppText>
      {trailing ? (
        <AppText weight="semibold" style={{ position: 'absolute', right: 18, color: variant === 'primary' ? colors.onPrimary : colors.primary }}>
          {trailing}
        </AppText>
      ) : null}
    </Pressable>
  );
}
