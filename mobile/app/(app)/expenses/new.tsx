import { useLocalSearchParams } from 'expo-router';

import { ExpenseForm } from '@/features/operations/ExpenseScreens';

export default function NewExpenseRoute() {
  const { trip } = useLocalSearchParams<{ trip?: string }>();
  return <ExpenseForm tripId={typeof trip === 'string' ? trip : ''} />;
}
