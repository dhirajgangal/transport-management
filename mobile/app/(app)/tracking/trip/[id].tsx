import { useLocalSearchParams } from 'expo-router';

import { TripRouteScreen } from '@/features/tracking/TrackingScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <TripRouteScreen tripId={String(Number(id))} />;
}
