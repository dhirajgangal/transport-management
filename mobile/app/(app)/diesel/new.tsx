import { useLocalSearchParams } from 'expo-router';

import { DieselForm } from '@/features/operations/DieselScreens';

export default function NewDieselRoute() {
  const { trip, edit } = useLocalSearchParams<{ trip?: string; edit?: string }>();
  return <DieselForm key={edit ?? 'new'} tripId={trip ?? ''} editId={Number(edit) || undefined} />;
}
