import { useLocalSearchParams } from 'expo-router';

import { MasterForm } from '@/features/masters/MasterForm';
import { partnerMaster } from '@/features/masters/catalog';

export default function EditPartnerRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterForm definition={partnerMaster} id={Number(id)} />;
}
