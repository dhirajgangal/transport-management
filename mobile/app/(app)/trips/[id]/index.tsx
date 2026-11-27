import { useLocalSearchParams } from 'expo-router';

import { TripDetail } from '@/features/operations/TripDetail';

export default function TripDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <TripDetail id={Number(id)} />;
}
