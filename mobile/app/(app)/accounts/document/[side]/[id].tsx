import { useLocalSearchParams } from 'expo-router';

import { DocumentScreen } from '@/features/accounting/OutstandingScreens';

export default function Route() {
  const { side, id } = useLocalSearchParams<{ side: string; id: string }>();
  return <DocumentScreen side={side === 'payment' ? 'payment' : 'receipt'} id={String(Number(id))} />;
}
