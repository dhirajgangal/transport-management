import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { Glyph } from '@/components/Glyph';
import { StatusBadge } from '@/components/StatusBadge';
import { textOf } from '@/features/operations/contract';
import { tripRouteSummary, tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space, touchTarget } from '@/theme/tokens';
import { formatBusinessDate } from '@/utils/money';

/**
 * One trip in a grouped list, route first. The route is the heading and wraps instead of clipping; the
 * trip code is small and muted underneath; vehicle, driver and status are supporting lines. A driver's row
 * never carries another person's name.
 */
export function TripRow({
  trip,
  role,
  onPress,
}: {
  trip: Record<string, unknown>;
  role: string;
  onPress: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const status = textOf(trip, 'status');
  const key = tripStatusLabelKey(status);
  const statusText = key ? t(key) : status;
  const code = textOf(trip, 'trip_number') || `#${String(trip.id)}`;
  const route = tripRouteSummary(trip);
  const heading = route.text || t('ops.noRoute');
  const day = textOf(trip, 'planned_start_date') ? formatBusinessDate(textOf(trip, 'planned_start_date'), locale) : '';
  const people = [textOf(trip, 'vehicle_registration_snapshot'), role === 'driver' ? '' : textOf(trip, 'driver_name_snapshot'), day].filter(Boolean).join(' · ');
  const via = route.between > 0 ? t('ops.viaCount', { count: route.between }) : '';
  return (
    <AnimatedPressable
      scale="card"
      accessibilityRole="button"
      accessibilityLabel={[heading, route.round ? t('ops.roundTrip') : '', code, statusText, people].filter(Boolean).join(', ')}
      onPress={onPress}
      style={{ minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: layout.cardPadding, paddingVertical: space.md }}
    >
      <View style={{ flex: 1, minWidth: 0, gap: space.xs }}>
        <AppText variant="heading" weight="semibold" numberOfLines={3}>{heading}</AppText>
        {route.round || via ? <AppText variant="caption" weight="semibold" style={{ flexShrink: 1 }}>{[route.round ? t('ops.roundTrip') : '', via].filter(Boolean).join(' · ')}</AppText> : null}
        <AppText variant="caption" muted numberOfLines={2}>{code}</AppText>
        {people ? <AppText variant="caption" numberOfLines={2}>{people}</AppText> : null}
        <View style={{ flexDirection: 'row', marginTop: space.xs }}>
          <StatusBadge label={statusText} tone={tripStatusTone(status)} />
        </View>
      </View>
      <Glyph name="forward" size={16} color={colors.muted} />
    </AnimatedPressable>
  );
}
