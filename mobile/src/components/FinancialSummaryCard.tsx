import { useRef, useState, type ElementRef } from 'react';
import { View } from 'react-native';
import { BlurTargetView } from 'expo-blur';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { Illustration, type Scene } from '@/components/Illustration';
import { AppText } from '@/components/AppText';
import { GlassSurface } from '@/components/GlassSurface';
import { useTheme } from '@/theme/ThemeProvider';
import { elevation, heroGradient, radius, space } from '@/theme/tokens';

/**
 * The hero: kit gradient carrying a real figure. With artwork (the dashboard) the figure sits in one
 * frosted panel under a small drawing; without it, white text sits on the gradient. `value` is shown
 * exactly as received; the card never invents or animates an amount.
 */
export function FinancialSummaryCard({
  label,
  value,
  note,
  artwork = true,
  scene = 'vehicles',
}: {
  label: string;
  value: string;
  note?: string;
  artwork?: boolean;
  scene?: Scene;
}) {
  const { colors, scheme } = useTheme();
  const target = useRef<ElementRef<typeof View>>(null);
  const [size, setSize] = useState({ width: 0, height: 0 });
  return (
    <View
      onLayout={(event) => {
        const { width, height } = event.nativeEvent.layout;
        setSize((current) => (current.width === width && current.height === height ? current : { width, height }));
      }}
      style={{ borderRadius: radius.hero, overflow: 'hidden', backgroundColor: heroGradient[1], boxShadow: scheme === 'light' ? elevation.hero : undefined }}
    >
      <BlurTargetView ref={target} style={{ position: 'absolute', left: 0, top: 0, right: 0, bottom: 0 }}>
        {size.width > 0 ? (
          <Svg width={size.width} height={size.height} accessible={false}>
            <Defs>
              <LinearGradient id="hero" x1="0" y1="0" x2="1" y2="1">
                <Stop offset="0" stopColor={heroGradient[0]} />
                <Stop offset="0.62" stopColor={heroGradient[1]} />
                <Stop offset="1" stopColor={heroGradient[2]} />
              </LinearGradient>
            </Defs>
            <Rect width={size.width} height={size.height} fill="url(#hero)" />
          </Svg>
        ) : null}
        {artwork ? (
          // Kept inside the strip above the panel, so it never sits behind the figure.
          <View style={{ position: 'absolute', right: space.sm, top: 2, width: 96 }}>
            <Illustration scene={scene} size="mini" />
          </View>
        ) : null}
      </BlurTargetView>
      {artwork ? (
        <View style={{ padding: space.md, paddingTop: 56 }}>
          <GlassSurface over="hero" blurTarget={target} style={{ borderRadius: radius.tile, padding: space.md }}>
            <AppText variant="label" style={{ color: colors.muted }}>{label}</AppText>
            <AppText variant="display" tabular adjustsFontSizeToFit numberOfLines={1}>{value}</AppText>
            {note ? <AppText variant="caption" muted>{note}</AppText> : null}
          </GlassSurface>
        </View>
      ) : (
        <View style={{ padding: space.lg, gap: space.xs }}>
          <AppText variant="label" style={{ color: colors.onPrimary }}>{label}</AppText>
          <AppText variant="display" tabular adjustsFontSizeToFit numberOfLines={1} style={{ color: colors.onPrimary }}>{value}</AppText>
          {note ? <AppText variant="caption" style={{ color: colors.onPrimary }}>{note}</AppText> : null}
        </View>
      )}
    </View>
  );
}
