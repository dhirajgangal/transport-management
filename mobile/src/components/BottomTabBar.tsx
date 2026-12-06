import { useEffect, useRef, useState } from 'react';
import { Platform, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import Animated, { useAnimatedStyle, useReducedMotion, useSharedValue, withSpring } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { CountBadge } from '@/components/CountBadge';
import { GlassSurface } from '@/components/GlassSurface';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { spring } from '@/theme/motion';
import { radius, space, touchTarget } from '@/theme/tokens';

const INDICATOR_WIDTH = 28;

export function BottomTabBar({
  tabs,
  active,
  onChange,
}: {
  tabs: { id: string; label: string; icon: KitIconName; badge?: number }[];
  active: string;
  onChange: (id: string) => void;
}) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const reduced = useReducedMotion();
  const [width, setWidth] = useState(0);
  // A route that is not one of this role's tabs highlights nothing.
  const found = tabs.findIndex((tab) => tab.id === active);
  const index = Math.max(0, found);
  const slot = tabs.length > 0 ? width / tabs.length : 0;
  const target = slot * index + (slot - INDICATOR_WIDTH) / 2;
  const x = useSharedValue(0);
  // The first placement jumps; later tab changes slide.
  const placed = useRef(false);
  useEffect(() => {
    if (slot === 0) {
      return;
    }
    x.set(placed.current && !reduced ? withSpring(target, spring.indicator) : target);
    placed.current = true;
  }, [reduced, slot, target, x]);
  const indicator = useAnimatedStyle(() => ({ transform: [{ translateX: x.value }] }));
  const bar = (
    <View
      accessibilityRole="tablist"
      onLayout={(event) => setWidth(event.nativeEvent.layout.width)}
      style={{ flexDirection: 'row', paddingTop: space.xs, paddingBottom: Math.max(insets.bottom, space.sm) }}
    >
      {slot > 0 && found >= 0 ? (
        <Animated.View
          pointerEvents="none"
          style={[{ position: 'absolute', top: 0, left: 0, width: INDICATOR_WIDTH, height: 3, borderRadius: radius.pill, backgroundColor: colors.primaryText }, indicator]}
        />
      ) : null}
      {tabs.map((tab) => {
        const selected = tab.id === active;
        const color = selected ? colors.primaryText : colors.muted;
        return (
          <AnimatedPressable
            key={tab.id}
            accessibilityRole="tab"
            accessibilityLabel={tab.badge ? `${tab.label}, ${t('saas.unreadCount', { count: tab.badge })}` : tab.label}
            accessibilityState={{ selected }}
            feedback={selected ? undefined : 'selection'}
            onPress={() => onChange(tab.id)}
            style={{ flex: 1, minHeight: touchTarget, alignItems: 'center', justifyContent: 'center', paddingVertical: space.xs, gap: 2 }}
          >
            <View>
              <KitIcon name={tab.icon} size={22} color={color} />
              <CountBadge count={tab.badge ?? 0} />
            </View>
            <AppText variant="tab" numberOfLines={1} maxFontSizeMultiplier={1.3} style={{ color }}>
              {tab.label}
            </AppText>
          </AnimatedPressable>
        );
      })}
    </View>
  );
  // Nothing scrolls under the Android bar, so there is nothing to frost there.
  if (Platform.OS !== 'ios') {
    return <View style={{ backgroundColor: colors.card, borderTopWidth: 1, borderTopColor: colors.line }}>{bar}</View>;
  }
  return <GlassSurface>{bar}</GlassSurface>;
}
