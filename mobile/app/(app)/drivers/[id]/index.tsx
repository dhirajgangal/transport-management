import { useLocalSearchParams } from 'expo-router';

import { MasterDetail } from '@/features/masters/MasterDetail';
import { driverMaster } from '@/features/masters/catalog';

export default function DriverDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterDetail definition={driverMaster} id={Number(id)} editHref={`/(app)/drivers/${id}/edit`} />;
}
