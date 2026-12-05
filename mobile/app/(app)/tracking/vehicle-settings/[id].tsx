import { useLocalSearchParams } from 'expo-router';

import { VehicleMileageSettingsScreen } from '@/features/tracking/FuelScreens';

export default function VehicleMileageSettingsRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <VehicleMileageSettingsScreen vehicleId={String(id)} />;
}
