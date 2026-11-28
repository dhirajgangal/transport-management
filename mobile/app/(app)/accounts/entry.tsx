import { useLocalSearchParams } from 'expo-router';

import { EntryForm, type EntryKind } from '@/features/accounting/EntryForm';

const kinds: EntryKind[] = ['receipt', 'payment', 'loan', 'cash-credit', 'capital', 'fixed', 'fastag', 'recharge', 'toll', 'compensation', 'transfer', 'emi', 'salary-pay', 'drawdown', 'repay', 'interest', 'aggregate', 'refund'];

export default function EntryRoute() {
  const params = useLocalSearchParams<{ kind?: string; account?: string }>();
  const kind = kinds.find((item) => item === params.kind) ?? 'receipt';
  return <EntryForm key={kind === 'receipt' || kind === 'payment' || kind === 'transfer' ? kind : 'entry'} kind={kind} accountId={params.account} />;
}
