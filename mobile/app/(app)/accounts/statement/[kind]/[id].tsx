import { useLocalSearchParams } from 'expo-router';

import { StatementScreen } from '@/features/accounting/StatementScreen';

export default function StatementRoute() {
  const { kind, id } = useLocalSearchParams<{ kind: 'payment' | 'fastag' | 'capital' | 'current'; id: string }>();
  const resolved = kind === 'fastag' || kind === 'capital' || kind === 'current' ? kind : 'payment';
  return <StatementScreen kind={resolved} id={Number(id)} />;
}
