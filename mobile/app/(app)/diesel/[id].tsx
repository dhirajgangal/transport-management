import { useLocalSearchParams } from 'expo-router';

import { DieselDetail } from '@/features/operations/DieselScreens';

export default function DieselDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <DieselDetail id={Number(id)} />;
}
