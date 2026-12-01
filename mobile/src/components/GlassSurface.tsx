import { useEffect, useState, type ElementRef, type ReactNode, type RefObject } from 'react';
import { AccessibilityInfo, Platform, View, type StyleProp, type ViewStyle } from 'react-native';
import { BlurView } from 'expo-blur';

import { useTheme } from '@/theme/ThemeProvider';
import { blur, glass } from '@/theme/tokens';

/** Android blurs efficiently from Android 12 (API 31). Older devices get the solid fallback. */
export function blurSupported(os: string, version: number | string): boolean {
  if (os === 'ios') {
    return true;
  }
  return os === 'android' && Number(version) >= 31;
}

function useReduceTransparency(): boolean {
  const [reduce, setReduce] = useState(false);
  useEffect(() => {
    if (Platform.OS !== 'ios') {
      return;
    }
    let active = true;
    void AccessibilityInfo.isReduceTransparencyEnabled().then((value) => {
      if (active) {
        setReduce(value);
      }
    });
    const subscription = AccessibilityInfo.addEventListener('reduceTransparencyChanged', setReduce);
    return () => {
      active = false;
      subscription.remove();
    };
  }, []);
  return reduce;
}

/**
 * The one frosted surface, so blur can be turned off in one place. Never use it behind tables,
 * forms, ledger rows or money confirmations.
 *
 * On Android a blur needs `blurTarget`, a ref to the `BlurTargetView` holding what sits behind.
 */
export function GlassSurface({
  children,
  over = 'canvas',
  blurTarget,
  intensity = blur.bar,
  style,
}: {
  children: ReactNode;
  over?: 'canvas' | 'hero';
  blurTarget?: RefObject<ElementRef<typeof View> | null>;
  intensity?: number;
  style?: StyleProp<ViewStyle>;
}) {
  const { scheme } = useTheme();
  const reduce = useReduceTransparency();
  const tokens = glass[scheme];
  const frosted = !reduce && blurSupported(Platform.OS, Platform.Version) && (Platform.OS === 'ios' || blurTarget !== undefined);
  const frame: ViewStyle = { overflow: 'hidden', borderWidth: 1, borderColor: tokens.border };
  if (!frosted) {
    return <View style={[frame, { backgroundColor: tokens.fallback }, style]}>{children}</View>;
  }
  return (
    <BlurView
      intensity={intensity}
      tint={scheme === 'dark' ? 'dark' : 'light'}
      blurMethod="dimezisBlurViewSdk31Plus"
      blurTarget={blurTarget}
      style={[frame, style]}
    >
      <View pointerEvents="none" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: tokens[over] }} />
      <View pointerEvents="none" style={{ position: 'absolute', top: 0, left: 0, right: 0, height: 1, backgroundColor: tokens.highlight }} />
      {children}
    </BlurView>
  );
}
