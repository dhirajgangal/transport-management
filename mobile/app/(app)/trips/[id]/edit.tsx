import { useLocalSearchParams } from 'expo-router';

import { TripForm } from '@/features/operations/TripForm';

export default function EditTripRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <TripForm id={Number(id)} />;
}
