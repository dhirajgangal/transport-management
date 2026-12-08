import { useState } from 'react';
import { useLocalSearchParams } from 'expo-router';

import { AppScreen } from '@/components/AppScreen';
import { LoadingState } from '@/components/LoadingState';
import { correctableAction } from '@/features/offline/entryPresentation';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { useSyncStore } from '@/sync/syncStore';

/** Opens a refused offline entry for correction. Only definite refusals are offered. */
export default function CorrectOfflineEntryRoute() {
  const { op } = useLocalSearchParams<{ op: string }>();
  const live = useSyncStore((state) => state.queue.find((item) => item.operation_uuid === String(op)));
  // Kept once found: saving the correction gives the entry a new send id.
  const [first, setFirst] = useState(live);
  if (live && !first) setFirst(live);
  const row = first ?? live;
  const action = row ? correctableAction(row) : null;
  if (!row || !action) return <AppScreen header={{ title: '', fallback: '/(app)/sync' }}><LoadingState /></AppScreen>;
  return <OfflineEntryScreen key={row.operation_uuid} action={action} correction={row} />;
}
