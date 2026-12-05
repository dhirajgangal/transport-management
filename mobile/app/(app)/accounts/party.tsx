import { useLocalSearchParams } from 'expo-router';

import { LedgerScreen } from '@/features/accounting/LedgerScreen';

export default function PartyLedgerRoute() {
  const params = useLocalSearchParams<{ id?: string }>();
  return <LedgerScreen key={params.id ?? 'all'} side="party" initialId={params.id} />;
}
