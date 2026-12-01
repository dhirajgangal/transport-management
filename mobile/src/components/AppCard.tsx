import { Platform, View, type ViewProps } from 'react-native';

import { useTheme } from '@/theme/ThemeProvider';
import { elevation, layout, radius } from '@/theme/tokens';

export function AppCard({ style, ...props }: ViewProps) {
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
        shadow,
        style,
      ]}
    />
  );
}
