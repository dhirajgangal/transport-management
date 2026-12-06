import { useEffect } from 'react';
import { AccessibilityInfo, View } from 'react-native';
import Animated, { FadeInDown, FadeOut, useReducedMotion } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { create } from 'zustand';

import { AppText } from '@/components/AppText';
import { Glyph, type GlyphName } from '@/components/Glyph';
import { Pop } from '@/components/Motion';
import { haptic } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { duration, toastMs } from '@/theme/motion';
import { elevation, layout, radius, space } from '@/theme/tokens';

/** success: the server confirmed. queued: kept on this device only. */
export type ToastKind = 'success' | 'error' | 'warning' | 'info' | 'queued' | 'synced';

type ToastState = { id: number; message: string | null; kind: ToastKind };

export const useToastStore = create<ToastState>(() => ({ id: 0, message: null, kind: 'success' }));

function show(kind: ToastKind, message: string): void {
  const current = useToastStore.getState();
  // The same message twice in a row is one notice, not two.
  if (current.message === message && current.kind === kind) {
    return;
  }
  useToastStore.setState({ id: current.id + 1, message, kind });
  haptic(kind === 'error' ? 'error' : kind === 'warning' ? 'warning' : kind === 'success' || kind === 'synced' ? 'success' : 'selection');
  AccessibilityInfo.announceForAccessibility?.(message);
}

/** Call only after the server has acknowledged the change. */
export function showSuccess(message: string): void {
  show('success', message);
}
export function showError(message: string): void {
  show('error', message);
}
export function showWarning(message: string): void {
  show('warning', message);
}
export function showInfo(message: string): void {
  show('info', message);
}
/** The entry waits on this device; never word it as saved on the server. */
export function showQueued(message: string): void {
  show('queued', message);
}
export function showSynced(message: string): void {
  show('synced', message);
}

export function hideToast(): void {
  useToastStore.setState({ message: null });
}

const look: Record<ToastKind, { icon: GlyphName; tone: 'success' | 'error' | 'warning' | 'primaryText'; long: boolean }> = {
  success: { icon: 'check', tone: 'success', long: false },
  synced: { icon: 'sync', tone: 'success', long: false },
  info: { icon: 'info', tone: 'primaryText', long: false },
  queued: { icon: 'offline', tone: 'warning', long: true },
  warning: { icon: 'warning', tone: 'warning', long: true },
  error: { icon: 'close', tone: 'error', long: true },
};

export function ToastHost() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const reduced = useReducedMotion();
  const { id, message, kind } = useToastStore();
  useEffect(() => {
    if (!message) {
      return;
    }
    // Problems stay longer so they can be read.
    const timer = setTimeout(hideToast, look[kind].long ? toastMs * 1.8 : toastMs);
    return () => clearTimeout(timer);
  }, [id, message, kind]);
  if (!message) {
    return null;
  }
  const { icon, tone } = look[kind];
  const accent = colors[tone];
  // Under the header, so it never covers a footer action or the tab bar.
  return (
    <View pointerEvents="none" style={{ position: 'absolute', left: space.lg, right: space.lg, top: insets.top + layout.headerHeight + space.lg }}>
      <Animated.View
        key={id}
        entering={reduced ? undefined : FadeInDown.duration(duration.base)}
        exiting={reduced ? undefined : FadeOut.duration(duration.fast)}
        accessibilityLiveRegion={kind === 'error' || kind === 'warning' ? 'assertive' : 'polite'}
        style={{ flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.md, borderRadius: radius.tile, backgroundColor: colors.card, borderWidth: 1, borderColor: accent, boxShadow: elevation.sheet }}
      >
        <Pop>
          <Glyph name={icon} color={accent} />
        </Pop>
        <AppText weight="semibold" style={{ flex: 1 }}>{message}</AppText>
      </Animated.View>
    </View>
  );
}
