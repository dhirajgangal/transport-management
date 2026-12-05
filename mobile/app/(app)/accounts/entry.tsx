import { Redirect, useLocalSearchParams } from 'expo-router';

import { EntryForm, type EntryKind } from '@/features/accounting/EntryForm';

const kinds: EntryKind[] = ['receipt', 'payment', 'loan', 'cash-credit', 'capital', 'fixed', 'fastag', 'recharge', 'toll', 'compensation', 'transfer', 'salary-pay', 'aggregate', 'refund'];

export default function EntryRoute() {
  const params = useLocalSearchParams<{ kind?: string; account?: string; party?: string }>();
  // Borrowing money entries are made from the record they belong to.
  if (params.kind === 'emi') return <Redirect href="/(app)/accounts/loans" />;
  if (params.kind === 'drawdown' || params.kind === 'repay' || params.kind === 'interest') return <Redirect href="/(app)/accounts/cash-credit" />;
  const kind = kinds.find((item) => item === params.kind) ?? 'receipt';
  return <EntryForm key={kind === 'receipt' || kind === 'payment' || kind === 'transfer' ? kind : 'entry'} kind={kind} accountId={params.account} presetParty={kind === 'receipt' ? params.party : undefined} />;
}
