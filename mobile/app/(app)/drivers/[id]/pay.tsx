import { useLocalSearchParams } from 'expo-router';

import { DriverPayScreen } from '@/features/drivers/DriverPayScreen';

export default function DriverPayRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <DriverPayScreen driverId={Number(id)} />;
}
