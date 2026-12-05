import { useLocalSearchParams } from 'expo-router';

import { OdometerScreen } from '@/features/operations/OdometerScreen';

export default function OdometerRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <OdometerScreen vehicleId={Number(id)} />;
}
