import { useLocalSearchParams } from 'expo-router';

import { MasterForm } from '@/features/masters/MasterForm';
import { partyMaster } from '@/features/masters/catalog';

export default function EditPartyRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterForm definition={partyMaster} id={Number(id)} />;
}
