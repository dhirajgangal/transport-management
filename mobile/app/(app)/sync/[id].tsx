import { useLocalSearchParams } from 'expo-router';

import { ConflictScreen } from '@/features/offline/ConflictScreen';

export default function SyncEntryRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <ConflictScreen operationUuid={String(id)} />;
}
