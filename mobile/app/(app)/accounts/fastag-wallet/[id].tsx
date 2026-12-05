import { useLocalSearchParams } from 'expo-router';

import { FastagWalletScreen } from '@/features/accounting/FastagScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <FastagWalletScreen id={String(Number(id))} />;
}
