import { useEffect } from 'react';
import { AccessibilityInfo, View } from 'react-native';
import Animated, { FadeInDown, FadeOut, useReducedMotion } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { create } from 'zustand';

import { AppText } from '@/components/AppText';
import { Glyph } from '@/components/Glyph';
import { Pop } from '@/components/Motion';
import { haptic } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { duration, toastMs } from '@/theme/motion';
import { elevation, layout, radius, space } from '@/theme/tokens';

type ToastState = { id: number; message: string | null };

export const useToastStore = create<ToastState>(() => ({ id: 0, message: null }));

/** Call only after the server has acknowledged the change. */
export function showSuccess(message: string): void {
  useToastStore.setState((state) => ({ id: state.id + 1, message }));
  haptic('success');
  AccessibilityInfo.announceForAccessibility?.(message);
}

export function hideToast(): void {
  useToastStore.setState({ message: null });
}

export function ToastHost() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const reduced = useReducedMotion();
  const { id, message } = useToastStore();
  useEffect(() => {
    if (!message) {
      return;
    }
    const timer = setTimeout(hideToast, toastMs);
    return () => clearTimeout(timer);
  }, [id, message]);
  if (!message) {
    return null;
  }
  // Under the header, so it never covers a footer action or the tab bar.
  return (
    <View pointerEvents="none" style={{ position: 'absolute', left: space.lg, right: space.lg, top: insets.top + layout.headerHeight + space.lg }}>
      <Animated.View
        key={id}
        entering={reduced ? undefined : FadeInDown.duration(duration.base)}
        exiting={reduced ? undefined : FadeOut.duration(duration.fast)}
        accessibilityLiveRegion="polite"
        style={{ flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.md, borderRadius: radius.tile, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.success, boxShadow: elevation.sheet }}
      >
        <Pop>
          <Glyph name="check" color={colors.success} />
        </Pop>
        <AppText weight="semibold" style={{ flex: 1 }}>{message}</AppText>
      </Animated.View>
    </View>
  );
}
