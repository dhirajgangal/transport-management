import { useLocalSearchParams } from 'expo-router';

import { ExpenseForm } from '@/features/operations/ExpenseScreens';

export default function NewExpenseRoute() {
  const { trip, edit } = useLocalSearchParams<{ trip?: string; edit?: string }>();
  return <ExpenseForm key={edit ?? 'new'} tripId={trip ?? ''} editId={Number(edit) || undefined} />;
}
