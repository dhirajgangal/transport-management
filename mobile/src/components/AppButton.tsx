import { ActivityIndicator, View, type StyleProp, type ViewStyle } from 'react-native';

import { AnimatedPressable, type AnimatedPressableProps } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space } from '@/theme/tokens';

export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'dangerSoft' | 'outline' | 'ghost';

export function AppButton({
  label,
  variant = 'primary',
  trailing,
  icon,
  loading = false,
  style,
  disabled,
  accessibilityState,
  ...props
}: Omit<AnimatedPressableProps, 'children'> & {
  label: string;
  variant?: ButtonVariant;
  trailing?: string;
  icon?: KitIconName;
  /** Shows a spinner and blocks the button until the server answers. */
  loading?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  const { colors } = useTheme();
  const filled = variant === 'primary' || variant === 'danger';
  const textColor = filled ? colors.onPrimary : variant === 'dangerSoft' ? colors.error : colors.primaryText;
  const background = variant === 'primary'
    ? colors.primary
    : variant === 'danger'
      ? colors.danger
      : variant === 'secondary' || variant === 'dangerSoft'
        ? colors.soft
        : 'transparent';
  return (
    <AnimatedPressable
      // The decorative chevron is not part of the button's name.
      accessibilityLabel={label}
      // Both flags are always sent: an omitted flag would leave the previous state on the native view.
      accessibilityState={{ ...accessibilityState, busy: loading || accessibilityState?.busy === true, disabled: Boolean(disabled) || loading }}
      disabled={disabled || loading}
      {...props}
      style={[
        {
          minHeight: layout.buttonHeight,
          borderRadius: radius.button,
          alignItems: 'center',
          justifyContent: 'center',
          paddingHorizontal: trailing || icon ? 44 : space.lg,
          paddingVertical: space.sm,
          backgroundColor: background,
          borderWidth: variant === 'outline' ? 1 : 0,
          borderColor: colors.primaryText,
        },
        style,
      ]}
    >
      {/* Full width, so a translated label wraps inside the button and is never measured short. */}
      <View style={{ alignSelf: 'stretch', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space.sm }}>
        {loading ? <ActivityIndicator size="small" color={textColor} /> : null}
        <AppText variant="button" style={[{ color: textColor, textAlign: 'center' }, loading ? null : { flex: 1 }]}>
          {label}
        </AppText>
      </View>
      {/* Pinned like the chevron: placed inline, Android measured a Hindi label short and hid its last word. */}
      {icon && !loading ? (
        <View pointerEvents="none" style={{ position: 'absolute', left: 18 }}>
          <KitIcon name={icon} size={18} color={textColor} />
        </View>
      ) : null}
      {trailing ? (
        <AppText variant="button" accessible={false} style={{ position: 'absolute', right: 18, color: textColor }}>
          {trailing}
        </AppText>
      ) : null}
    </AnimatedPressable>
  );
}
