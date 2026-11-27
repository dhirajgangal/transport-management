import { useLocalSearchParams } from 'expo-router';

import { MasterDetail } from '@/features/masters/MasterDetail';
import { vehicleMaster } from '@/features/masters/catalog';

export default function VehicleDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterDetail definition={vehicleMaster} id={Number(id)} editHref={`/(app)/vehicles/${id}/edit`} />;
}
