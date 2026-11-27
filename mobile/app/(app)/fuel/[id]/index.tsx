import { useLocalSearchParams } from 'expo-router';

import { MasterDetail } from '@/features/masters/MasterDetail';
import { pumpMaster } from '@/features/masters/catalog';

export default function PumpDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterDetail definition={pumpMaster} id={Number(id)} editHref={`/(app)/fuel/${id}/edit`} />;
}
