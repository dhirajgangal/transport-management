import { useLocalSearchParams } from 'expo-router';

import { SettlementScreen } from '@/features/accounting/SettlementScreen';

export default function SettlementRoute() {
  const { trip } = useLocalSearchParams<{ trip?: string }>();
  return <SettlementScreen initialTripId={trip ?? ''} />;
}
