import { useLocalSearchParams } from 'expo-router';

import { MasterForm } from '@/features/masters/MasterForm';
import { driverMaster } from '@/features/masters/catalog';

export default function EditDriverRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterForm definition={driverMaster} id={Number(id)} />;
}
