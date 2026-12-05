import { useLocalSearchParams } from 'expo-router';

import { CashCreditScreen } from '@/features/accounting/BorrowingScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <CashCreditScreen id={String(Number(id))} />;
}
