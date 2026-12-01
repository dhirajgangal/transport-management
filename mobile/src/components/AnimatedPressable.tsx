import type { ReactNode } from 'react';
import { Pressable, type GestureResponderEvent, type PressableProps, type StyleProp, type ViewStyle } from 'react-native';
import Animated, { useAnimatedStyle, useReducedMotion, useSharedValue, withSpring } from 'react-native-reanimated';

import { haptic, type HapticEvent } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { pressScale, pressedOpacity, spring } from '@/theme/motion';

const Animatable = Animated.createAnimatedComponent(Pressable);

export type AnimatedPressableProps = Omit<PressableProps, 'style' | 'children'> & {
  children?: ReactNode;
  style?: StyleProp<ViewStyle>;
  /** `card` moves less than `button`. `none` keeps only the ripple and the opacity change. */
  scale?: 'button' | 'card' | 'none';
  feedback?: HapticEvent;
};

/**
 * Press feedback only. `onPress` is passed through and runs at once: no request ever waits for an
 * animation, and the caller's disabled state is the only thing that blocks a second tap.
 */
export function AnimatedPressable({
  children,
  style,
  scale = 'button',
  feedback,
  disabled,
  onPress,
  onPressIn,
  onPressOut,
  ...props
}: AnimatedPressableProps) {
  const { colors } = useTheme();
  const reduced = useReducedMotion();
  const size = useSharedValue(1);
  const opacity = useSharedValue(1);
  const animated = useAnimatedStyle(() => ({ transform: [{ scale: size.value }] }));
  const dim = useAnimatedStyle(() => ({ opacity: opacity.value }));
  return (
    <Animatable
      accessibilityRole="button"
      disabled={disabled}
      android_ripple={{ color: colors.ripple, foreground: true }}
      onPress={(event: GestureResponderEvent) => {
        if (feedback) {
          haptic(feedback);
        }
        onPress?.(event);
      }}
      onPressIn={(event: GestureResponderEvent) => {
        if (!reduced && scale !== 'none') {
          size.set(withSpring(pressScale[scale], spring.press));
        }
        opacity.set(pressedOpacity);
        onPressIn?.(event);
      }}
      onPressOut={(event: GestureResponderEvent) => {
        size.set(reduced ? 1 : withSpring(1, spring.press));
        opacity.set(1);
        onPressOut?.(event);
      }}
      {...props}
      style={[{ overflow: 'hidden' }, style, animated, disabled ? { opacity: 0.5 } : dim]}
    >
      {children}
    </Animatable>
  );
}
