import { useLocalSearchParams } from 'expo-router';

import { TicketScreen } from '@/features/support/SupportScreens';

export default function TicketRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <TicketScreen id={id} />;
}
