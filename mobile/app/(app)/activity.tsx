import { useLocalSearchParams } from 'expo-router';

import { ActivityScreen } from '@/features/activity/ActivityScreen';

export default function ActivityRoute() {
  const { subject, id } = useLocalSearchParams<{ subject?: string; id?: string }>();
  return <ActivityScreen subject={subject} id={id} />;
}
