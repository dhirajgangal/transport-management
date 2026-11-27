import { useLocalSearchParams } from 'expo-router';

import { MasterDetail } from '@/features/masters/MasterDetail';
import { partyMaster } from '@/features/masters/catalog';

export default function PartyDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterDetail definition={partyMaster} id={Number(id)} editHref={`/(app)/parties/${id}/edit`} />;
}
