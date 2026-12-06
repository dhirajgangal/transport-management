import type { ReactNode } from 'react';
import { Platform, type StyleProp, type ViewStyle } from 'react-native';
import Animated, { FadeInDown, ReduceMotion, useReducedMotion, ZoomIn } from 'react-native-reanimated';

import { duration, spring, staggerMs } from '@/theme/motion';

/** Both play once, when the content mounts, and not at all with reduced motion on. */

/** Content arriving. `index` staggers neighbours; the delay is capped so nothing is kept waiting. */
export function Appear({ index = 0, style, children }: { index?: number; style?: StyleProp<ViewStyle>; children: ReactNode }) {
  return (
    <Animated.View entering={FadeInDown.delay(Math.min(index, 4) * staggerMs).duration(duration.base).reduceMotion(ReduceMotion.System)} style={style}>
      {children}
    </Animated.View>
  );
}

/** A badge or tick appearing. Give it a `key` to pop again when its value changes. */
export function Pop({ style, children }: { style?: StyleProp<ViewStyle>; children: ReactNode }) {
  return (
    <Animated.View entering={ZoomIn.springify().damping(spring.pop.damping).stiffness(spring.pop.stiffness).reduceMotion(ReduceMotion.System)} style={style}>
      {children}
    </Animated.View>
  );
}

/** How a stack changes screens. Android gets an explicit slide or rise; iOS keeps its own. */
export function useScreenAnimation(kind: 'push' | 'rise') {
  const reduced = useReducedMotion();
  if (reduced) return 'none' as const;
  if (Platform.OS !== 'android') return 'default' as const;
  return kind === 'push' ? ('slide_from_right' as const) : ('fade_from_bottom' as const);
}
