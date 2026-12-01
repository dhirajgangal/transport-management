import { useTranslation } from 'react-i18next';

import { ListItem } from '@/components/ListItem';
import { StatusBadge } from '@/components/StatusBadge';
import { textOf } from '@/features/operations/contract';
import { tripRoute, tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';

/** One trip in a grouped list. A driver's row never carries another person's name. */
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
  const status = textOf(trip, 'status');
  const key = tripStatusLabelKey(status);
  const people = [textOf(trip, 'vehicle_registration_snapshot'), role === 'driver' ? '' : textOf(trip, 'driver_name_snapshot')]
    .filter(Boolean)
    .join(' · ');
  const route = tripRoute(trip);
  return (
    <ListItem
      icon="route"
      title={textOf(trip, 'trip_number') || `#${String(trip.id)}`}
      subtitle={route || people || undefined}
      detail={route && people ? people : undefined}
      right={<StatusBadge label={key ? t(key) : status} tone={tripStatusTone(status)} />}
      onPress={onPress}
    />
  );
}
