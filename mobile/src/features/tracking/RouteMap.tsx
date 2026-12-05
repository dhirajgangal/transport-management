import { useState } from 'react';
import { View } from 'react-native';
import Svg, { Circle, Line, Polyline } from 'react-native-svg';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

export type Spot = { latitude: number; longitude: number };

const HEIGHT = 260;
const PAD = 28;

/** Places positions on a flat canvas, north up, keeping the same scale on both axes. */
export function project(spots: Spot[], width: number, height: number): { x: number; y: number }[] {
  if (spots.length === 0) return [];
  const squeeze = Math.cos((spots[0]!.latitude * Math.PI) / 180);
  const xs = spots.map((s) => s.longitude * squeeze);
  const ys = spots.map((s) => s.latitude);
  const [minX, maxX, minY, maxY] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
  // About 200 m, so a standing vehicle is not blown up into a false journey.
  const span = Math.max(maxX - minX, maxY - minY, 0.002);
  const scale = (Math.min(width, height) - PAD * 2) / span;
  return xs.map((x, i) => ({ x: width / 2 + (x - (minX + maxX) / 2) * scale, y: height / 2 - (ys[i]! - (minY + maxY) / 2) * scale }));
}

/** A drawing of positions, not a street map: no map provider is approved. */
export function RouteMap({ spots, path = false }: { spots: Spot[]; path?: boolean }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const [width, setWidth] = useState(0);
  const points = project(spots, width, HEIGHT);
  const last = points[points.length - 1];
  return (
    <View
      accessible
      accessibilityRole="image"
      accessibilityLabel={t('track.mapLabel', { count: spots.length })}
      onLayout={(event) => setWidth(event.nativeEvent.layout.width)}
      style={{ height: HEIGHT, borderRadius: radius.card, backgroundColor: colors.soft, overflow: 'hidden' }}
    >
      <Svg width={width} height={HEIGHT}>
        {[1, 2, 3].map((n) => <Line key={`h${n}`} x1={0} x2={width} y1={(HEIGHT / 4) * n} y2={(HEIGHT / 4) * n} stroke={colors.line} />)}
        {[1, 2, 3].map((n) => <Line key={`v${n}`} y1={0} y2={HEIGHT} x1={(width / 4) * n} x2={(width / 4) * n} stroke={colors.line} />)}
        {path && points.length > 1 ? <Polyline points={points.map((p) => `${p.x},${p.y}`).join(' ')} stroke={colors.primaryText} strokeWidth={5} fill="none" strokeLinejoin="round" /> : null}
        {path && points[0] ? <Circle cx={points[0].x} cy={points[0].y} r={8} fill={colors.success} /> : null}
        {path && last ? <Circle cx={last.x} cy={last.y} r={8} fill={colors.primaryText} /> : null}
        {path ? null : points.map((p, i) => <Circle key={i} cx={p.x} cy={p.y} r={9} fill={colors.primaryText} />)}
      </Svg>
      <View style={{ position: 'absolute', left: space.sm, bottom: space.sm, backgroundColor: colors.card, borderRadius: radius.card, paddingHorizontal: space.sm }}>
        <AppText variant="caption">{t('track.illustrative')}</AppText>
      </View>
    </View>
  );
}
