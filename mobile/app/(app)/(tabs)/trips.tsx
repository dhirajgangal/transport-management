import { useLocalSearchParams } from 'expo-router';

import { TripList } from '@/features/operations/TripList';

export default function TripsRoute() {
  // A dashboard card opens the list already filtered.
  const { status } = useLocalSearchParams<{ status?: string }>();
  return <TripList key={status ?? 'all'} initialStatus={status} />;
}
