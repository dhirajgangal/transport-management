import { useLocalSearchParams } from 'expo-router';

import { MasterForm } from '@/features/masters/MasterForm';
import { pumpMaster } from '@/features/masters/catalog';

export default function EditPumpRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterForm definition={pumpMaster} id={Number(id)} />;
}
