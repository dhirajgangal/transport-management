import { useLocalSearchParams } from 'expo-router';

import { LoanScreen } from '@/features/accounting/BorrowingScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <LoanScreen id={String(Number(id))} />;
}
