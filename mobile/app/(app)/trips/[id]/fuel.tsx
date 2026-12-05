import { useLocalSearchParams } from 'expo-router';

import { TankReadingsScreen } from '@/features/tracking/FuelScreens';

export default function TripFuelRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <TankReadingsScreen tripId={String(id)} />;
}
