import { StyleSheet, View } from 'react-native';
import Svg, { Circle, Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { useTheme } from '@/theme/ThemeProvider';

/** The soft gradient behind the signed-out screens. Decoration only: it takes no touches. */
export function Backdrop() {
  const { colors } = useTheme();
  return (
    <View pointerEvents="none" accessible={false} importantForAccessibility="no-hide-descendants" style={StyleSheet.absoluteFill}>
      <Svg width="100%" height="100%">
        <Defs>
          <LinearGradient id="backdrop" x1="0" y1="0" x2="0" y2="1">
            <Stop offset="0" stopColor={colors.soft} stopOpacity="1" />
            <Stop offset="0.65" stopColor={colors.background} stopOpacity="1" />
          </LinearGradient>
        </Defs>
        <Rect width="100%" height="100%" fill="url(#backdrop)" />
        <Circle cx="92%" cy="8%" r="110" fill={colors.primaryText} fillOpacity="0.07" />
        <Circle cx="4%" cy="34%" r="70" fill={colors.primaryText} fillOpacity="0.05" />
      </Svg>
    </View>
  );
}
