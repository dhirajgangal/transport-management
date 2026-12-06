import { memo } from 'react';
import { useWindowDimensions, View } from 'react-native';
import Svg, { Defs, Ellipse, LinearGradient, Path, Stop } from 'react-native-svg';

import { artPalette } from '@/components/art/palette';
import { scenes, type Scene } from '@/components/art/scenes';
import type { KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';

export type { Scene };

/** Widths in dp. The 8:5 shape never changes, so nothing is stretched. */
const SIZES = { mini: 88, compact: 112, card: 180, banner: 148, lead: 272, hero: 320 } as const;
export type ArtSize = keyof typeof SIZES;

const BY_ICON: Partial<Record<KitIconName, Scene>> = {
  trip: 'trips', route: 'trips', truck: 'vehicles', vehicles: 'vehicles', diesel: 'diesel', expense: 'expenses',
  'chart-accounts': 'accounting', analytics: 'reports', wallet: 'payments', subscription: 'subscription',
  support: 'support', notifications: 'notifications', sync: 'sync', offline: 'offline', lock: 'locked',
  warning: 'error', driver: 'drivers', team: 'team', company: 'welcome',
};

export function sceneFor(icon: KitIconName): Scene {
  return BY_ICON[icon] ?? 'documents';
}

/**
 * The app's own drawings, painted for the current theme. They carry no information: the title and
 * text beside them say everything, so screen readers skip them.
 */
export const Illustration = memo(function Illustration({ scene, size = 'card' }: { scene: Scene; size?: ArtSize }) {
  const { scheme } = useTheme();
  const c = artPalette[scheme];
  // Sized in numbers: a percentage width with a cap would keep the uncapped height and leave a gap.
  const { width: screen, height } = useWindowDimensions();
  // Short screens give the large drawings less room, so the form below stays in view.
  const wanted = height < 700 && (size === 'lead' || size === 'hero') ? 220 : SIZES[size];
  const width = Math.min(wanted, screen - 48);
  return (
    <View testID={`illustration-${scene}`} accessibilityElementsHidden importantForAccessibility="no-hide-descendants" style={{ width: '100%', alignItems: 'center' }}>
      <Svg width={width} height={width / 1.6} viewBox="0 0 320 200">
        <Defs>
          <LinearGradient id="brand" x1="0" y1="0" x2="1" y2="1">
            <Stop offset="0" stopColor={c.blueLight} />
            <Stop offset="1" stopColor={c.blue} />
          </LinearGradient>
          <LinearGradient id="warm" x1="0" y1="0" x2="1" y2="1">
            <Stop offset="0" stopColor={c.amber} />
            <Stop offset="1" stopColor={c.amberDeep} />
          </LinearGradient>
          <LinearGradient id="paper" x1="0" y1="0" x2="0" y2="1">
            <Stop offset="0" stopColor={c.paper} />
            <Stop offset="1" stopColor={c.paperShade} />
          </LinearGradient>
          <LinearGradient id="glass" x1="0" y1="0" x2="1" y2="1">
            <Stop offset="0" stopColor={c.cyan} />
            <Stop offset="0.55" stopColor={c.blueDeep} />
            <Stop offset="1" stopColor={c.ink} />
          </LinearGradient>
          <LinearGradient id="green" x1="0" y1="0" x2="1" y2="1">
            <Stop offset="0" stopColor={c.green} />
            <Stop offset="1" stopColor={c.greenDeep} />
          </LinearGradient>
          <LinearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
            <Stop offset="0" stopColor={c.sky} />
            <Stop offset="1" stopColor={c.skyFade} />
          </LinearGradient>
        </Defs>
        <Ellipse cx={160} cy={108} rx={152} ry={90} fill="url(#sky)" />
        <Path d="M24 150c34-34 66-34 100-8 34-40 78-46 114-8 22-16 42-12 58 6-18 36-76 58-136 58-66 0-118-18-136-48z" fill={c.hill} opacity={0.55} />
        {scenes[scene](c)}
      </Svg>
    </View>
  );
});
