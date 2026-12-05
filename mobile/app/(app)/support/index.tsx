import { useLocalSearchParams } from 'expo-router';

import { TicketListScreen } from '@/features/support/SupportScreens';

export default function SupportRoute() {
  const { subject } = useLocalSearchParams<{ subject?: string }>();
  return <TicketListScreen key={subject} subject={subject} />;
}
