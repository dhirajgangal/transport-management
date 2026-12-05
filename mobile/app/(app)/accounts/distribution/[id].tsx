import { useLocalSearchParams } from 'expo-router';

import { SchemeScreen } from '@/features/partners/DistributionScreens';

export default function SchemeRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <SchemeScreen id={id} />;
}
