import { Platform, StyleSheet, View, type ViewProps } from 'react-native';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { useTheme } from '@/theme/ThemeProvider';
import { elevation, layout, radius } from '@/theme/tokens';

/**
 * `premium` is for a screen's summary figures: a soft diagonal tint. Leave long lists on the plain
 * card, which draws nothing extra while scrolling.
 */
export function AppCard({ style, variant = 'plain', children, ...props }: ViewProps & { variant?: 'plain' | 'premium' }) {
  const { colors, scheme } = useTheme();
  // Cards scroll, so Android uses its native elevation: a `boxShadow` on every card cost one frame
  // in five on the test emulator. iOS draws the kit's soft tinted shadow.
  const shadow = scheme !== 'light'
    ? null
    : Platform.OS === 'android'
      ? { elevation: 1, shadowColor: colors.muted }
      : { boxShadow: elevation.card };
  return (
    <View
      {...props}
      style={[
        {
          backgroundColor: colors.card,
          borderRadius: radius.card,
          borderWidth: 1,
          borderColor: colors.line,
          padding: layout.cardPadding,
        },
        variant === 'premium' && { overflow: 'hidden' },
        shadow,
        style,
      ]}
    >
      {variant === 'premium' ? (
        // The wrapper reaches the card's edges; a percentage size on the Svg alone stops at the padding.
        <View style={StyleSheet.absoluteFill} pointerEvents="none">
          <Svg width="100%" height="100%" accessible={false}>
            <Defs>
              <LinearGradient id="card" x1="0" y1="0" x2="1" y2="1">
                <Stop offset="0.35" stopColor={colors.card} />
                <Stop offset="1" stopColor={colors.soft} />
              </LinearGradient>
            </Defs>
            <Rect width="100%" height="100%" fill="url(#card)" />
          </Svg>
        </View>
      ) : null}
      {children}
    </View>
  );
}
