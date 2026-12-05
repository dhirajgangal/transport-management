import { useLocalSearchParams } from 'expo-router';

import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import type { OfflineAction } from '@/features/offline/offlineActions';

export default function NewOfflineEntryRoute() {
  const { type } = useLocalSearchParams<{ type?: string }>();
  const action: OfflineAction = type === 'newTrip' || type === 'load' || type === 'trip' || type === 'diesel' || type === 'odometer' ? type : 'expense';
  return <OfflineEntryScreen key={action} action={action} />;
}
