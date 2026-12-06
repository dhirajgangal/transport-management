import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/**
 * The ordered places of one parent trip, top to bottom. Each name wraps, so a long city or a translated
 * label is never clipped. The order is the recorded order; nothing is added.
 */
export function RouteTimeline({ places }: { places: string[] }) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <View accessible accessibilityLabel={places.join(', ')} style={{ gap: 0 }}>
      {places.map((place, index) => {
        const first = index === 0;
        const last = index === places.length - 1;
        return (
          <View key={`${index}-${place}`} style={{ flexDirection: 'row', gap: space.md, minHeight: 40 }}>
            <View style={{ width: 16, alignItems: 'center' }}>
              <View style={{ width: 2, flex: 1, backgroundColor: first ? 'transparent' : colors.line }} />
              <View style={{ width: first || last ? 14 : 10, height: first || last ? 14 : 10, borderRadius: 7, backgroundColor: last ? colors.success : first ? colors.primaryText : colors.card, borderWidth: 2, borderColor: last ? colors.success : colors.primaryText }} />
              <View style={{ width: 2, flex: 1, backgroundColor: last ? 'transparent' : colors.line }} />
            </View>
            <View style={{ flex: 1, minWidth: 0, justifyContent: 'center', paddingVertical: space.xs }}>
              <AppText weight={first || last ? 'semibold' : 'regular'}>{place}</AppText>
              {first || last ? <AppText variant="caption" muted>{t(first ? 'ops.routeStart' : 'ops.routeEnd')}</AppText> : null}
            </View>
          </View>
        );
      })}
    </View>
  );
}
