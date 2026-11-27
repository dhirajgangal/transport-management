import { useLocalSearchParams } from 'expo-router';

import { DieselForm } from '@/features/operations/DieselScreens';

export default function NewDieselRoute() {
  const { trip } = useLocalSearchParams<{ trip?: string }>();
  return <DieselForm tripId={trip ?? ''} />;
}
