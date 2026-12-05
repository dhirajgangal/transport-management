import { useLocalSearchParams } from 'expo-router';

import { ReportScreen } from '@/features/reports/ReportScreens';

export default function ReportRoute() {
  const { type } = useLocalSearchParams<{ type: string }>();
  return <ReportScreen type={String(type)} />;
}
