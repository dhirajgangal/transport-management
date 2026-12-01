import { useRef, useState, type ElementRef } from 'react';
import { View } from 'react-native';
import { BlurTargetView } from 'expo-blur';
import { Image } from 'expo-image';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { AppText } from '@/components/AppText';
import { GlassSurface } from '@/components/GlassSurface';
import { useTheme } from '@/theme/ThemeProvider';
import { elevation, heroGradient, radius, space } from '@/theme/tokens';

const truck = require('../../assets/kit/highway-truck.png') as number;

/**
 * The hero: kit gradient carrying a real figure. With artwork (the dashboard) the figure sits in one
 * frosted panel over the highway image; without it, white text sits on the gradient. `value` is shown
 * exactly as received; the card never invents or animates an amount.
 */
export function FinancialSummaryCard({
  label,
  value,
  note,
  artwork = true,
}: {
  label: string;
  value: string;
  note?: string;
  artwork?: boolean;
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
          <Image source={truck} contentFit="cover" accessible={false} style={{ position: 'absolute', right: 0, top: 0, width: '68%', height: '62%', opacity: 0.9 }} />
        ) : null}
      </BlurTargetView>
      {artwork ? (
        <View style={{ paddingTop: 72, padding: space.md }}>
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
