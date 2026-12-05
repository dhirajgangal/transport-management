import { useLocalSearchParams } from 'expo-router';

import { MileageDetailScreen } from '@/features/tracking/MileageScreens';

export default function Route() {
  const [kind, id] = String(useLocalSearchParams<{ id: string }>().id).split('-');
  return <MileageDetailScreen key={`${kind}${id}`} kind={kind === 'driver' ? 'driver' : 'vehicle'} id={String(Number(id))} />;
}
