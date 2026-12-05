import { useLocalSearchParams } from 'expo-router';

import { FastagImportScreen } from '@/features/accounting/FastagScreens';

export default function Route() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <FastagImportScreen id={String(Number(id))} />;
}
