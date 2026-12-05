import { useLocalSearchParams } from 'expo-router';

import { VehicleTrackingScreen } from '@/features/tracking/TrackingScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <VehicleTrackingScreen vehicleId={String(Number(id))} />;
}
