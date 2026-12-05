import { useLocalSearchParams } from 'expo-router';

import { OutstandingScreen } from '@/features/accounting/OutstandingScreens';

export default function Route() {
  const { side } = useLocalSearchParams<{ side?: string }>();
  return <OutstandingScreen side={side === 'payable' ? 'payable' : 'receivable'} />;
}
