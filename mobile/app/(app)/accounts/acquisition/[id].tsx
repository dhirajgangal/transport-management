import { useLocalSearchParams } from 'expo-router';

import { InvestmentScreen } from '@/features/partners/PartnerScreens';

export default function AcquisitionRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <InvestmentScreen id={Number(id)} />;
}
