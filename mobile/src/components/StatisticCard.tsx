import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useReducedMotion } from 'react-native-reanimated';

import { SpotArt, type Spot } from '@/components/art/spots';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, radius, space } from '@/theme/tokens';

const touchIcon = 32;

const COUNT_MS = 500;

/**
 * Counts up once, from zero, for whole-number counts only. Money is never animated through
 * intermediate values: a figure on screen is always a figure the server sent.
 */
export function useCountUp(target: number | null | undefined): number | null {
  const reduced = useReducedMotion();
  const [shown, setShown] = useState<number | null>(null);
  const [done, setDone] = useState(false);
  useEffect(() => {
    if (done || reduced || typeof target !== 'number' || target <= 0) {
      return;
    }
    const started = Date.now();
    const timer = setInterval(() => {
      const progress = Math.min(1, (Date.now() - started) / COUNT_MS);
      setShown(Math.round(target * progress));
      if (progress >= 1) {
        clearInterval(timer);
        setDone(true);
      }
    }, 32);
    return () => clearInterval(timer);
  }, [done, reduced, target]);
  if (typeof target !== 'number') {
    return null;
  }
  return done || reduced || target <= 0 || shown === null ? target : Math.min(shown, target);
}

export function StatisticCard({
  label,
  value,
  note,
  icon,
  art,
  onPress,
}: {
  label: string;
  value: string;
  note?: string;
  icon?: KitIconName;
  /** A small colour drawing above the label. It never shares a line with the figure. */
  art?: Spot;
  onPress?: () => void;
}) {
  const { colors } = useTheme();
  const card = (
    <AppCard variant="premium" style={{ flexGrow: 1, gap: space.xs }}>
      {art ? <SpotArt name={art} size={touchIcon + 4} /> : icon ? (
        <View style={{ width: touchIcon, height: touchIcon, borderRadius: radius.input, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          <KitIcon name={icon} size={iconSize.sm} color={colors.primaryText} />
        </View>
      ) : null}
      <AppText variant="caption" muted>{label}</AppText>
      <AppText variant="display" tabular adjustsFontSizeToFit numberOfLines={1}>{value}</AppText>
      {note ? <AppText variant="caption" muted>{note}</AppText> : null}
    </AppCard>
  );
  return (
    <View style={{ flex: 1, minWidth: 0 }}>
      {onPress ? (
        <AnimatedPressable scale="card" onPress={onPress} accessibilityLabel={`${label} ${value}`} style={{ flexGrow: 1 }}>
          {card}
        </AnimatedPressable>
      ) : card}
    </View>
  );
}
