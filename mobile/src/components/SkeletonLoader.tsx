import { useEffect, useState } from 'react';
import { Animated, View } from 'react-native';

import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';

export function SkeletonLoader() {
  const { colors } = useTheme();
  const [opacity] = useState(() => new Animated.Value(0.4));
  useEffect(() => {
    const animation = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 1, duration: 300, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.4, duration: 300, useNativeDriver: true }),
      ]),
    );
    animation.start();
    return () => animation.stop();
  }, [opacity]);
  return (
    <View accessibilityRole="progressbar" style={{ gap: 12 }}>
      {[0, 1, 2].map((item) => (
        <Animated.View
          key={item}
          style={{
            height: 72,
            borderRadius: radius.card,
            backgroundColor: colors.soft,
            opacity,
          }}
        />
      ))}
    </View>
  );
}
