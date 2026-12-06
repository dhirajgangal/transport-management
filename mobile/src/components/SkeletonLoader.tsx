import { useEffect } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import Animated, { cancelAnimation, useAnimatedStyle, useReducedMotion, useSharedValue, withRepeat, withTiming } from 'react-native-reanimated';

import { AppCard } from '@/components/AppCard';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space } from '@/theme/tokens';

/** Placeholder shaped like the content that is coming. Static when reduced motion is on. */
export function SkeletonLoader({ variant = 'list', rows = 4 }: { variant?: 'list' | 'detail' | 'form'; rows?: number }) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const opacity = useSharedValue(1);
  useEffect(() => {
    if (reduced) {
      return;
    }
    opacity.set(withRepeat(withTiming(0.45, { duration: 900 }), -1, true));
    return () => cancelAnimation(opacity);
  }, [opacity, reduced]);
  const pulse = useAnimatedStyle(() => ({ opacity: opacity.value }));
  const bar = (width: `${number}%`, height = 12) => (
    <View style={{ width, height, borderRadius: 6, backgroundColor: colors.soft }} />
  );
  return (
    <Animated.View accessible accessibilityRole="progressbar" accessibilityLabel={t('common.loading')} style={[{ gap: layout.stackGap }, pulse]}>
      {variant === 'form' ? (
        <AppCard style={{ gap: layout.stackGap }}>
          {Array.from({ length: rows }, (_, index) => (
            <View key={index} style={{ gap: layout.labelGap }}>
              {bar('35%', 10)}
              <View style={{ height: layout.fieldHeight, borderRadius: radius.input, backgroundColor: colors.soft }} />
            </View>
          ))}
        </AppCard>
      ) : null}
      {variant === 'detail' ? (
        <AppCard style={{ gap: space.md }}>
          {bar('40%', 18)}
          {bar('70%')}
          {bar('55%')}
        </AppCard>
      ) : null}
      {variant === 'form' ? null : <AppCard style={{ padding: 0 }}>
        {Array.from({ length: rows }, (_, index) => (
          <View key={index} style={{ flexDirection: 'row', gap: space.md, padding: layout.cardPadding, borderTopWidth: index === 0 ? 0 : 1, borderTopColor: colors.line }}>
            <View style={{ width: layout.iconTile, height: layout.iconTile, borderRadius: radius.input, backgroundColor: colors.soft }} />
            <View style={{ flex: 1, gap: space.sm, justifyContent: 'center' }}>
              {bar('60%')}
              {bar('35%', 10)}
            </View>
          </View>
        ))}
      </AppCard>}
    </Animated.View>
  );
}
