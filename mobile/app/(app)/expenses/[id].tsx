import { useLocalSearchParams } from 'expo-router';

import { ExpenseDetail } from '@/features/operations/ExpenseScreens';

export default function ExpenseDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <ExpenseDetail id={Number(id)} />;
}
