import { useLocalSearchParams } from 'expo-router';

import { RouteStopsScreen } from '@/features/operations/RouteStopsScreen';

export default function RouteStopsRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <RouteStopsScreen tripId={Number(id)} />;
}
