import { useLocalSearchParams } from 'expo-router';

import { FastagReconciliationScreen } from '@/features/accounting/FastagScreens';

export default function Route() {
  const params = useLocalSearchParams<{ import?: string }>();
  return <FastagReconciliationScreen importId={Number(params.import) > 0 ? String(Number(params.import)) : ''} />;
}
