import { useLocalSearchParams } from 'expo-router';

import { MasterDetail } from '@/features/masters/MasterDetail';
import { partnerMaster } from '@/features/masters/catalog';

export default function PartnerDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterDetail definition={partnerMaster} id={Number(id)} editHref={`/(app)/partners/${id}/edit`} />;
}
