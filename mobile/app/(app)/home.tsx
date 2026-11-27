import { SafeAreaView } from 'react-native-safe-area-context';

import { OwnerDashboard } from '@/features/home/OwnerDashboard';
import { useTheme } from '@/theme/ThemeProvider';

export default function HomeRoute() {
  const { colors, scheme } = useTheme();
  return (
    <SafeAreaView edges={['top']} style={{ flex: 1, backgroundColor: scheme === 'dark' ? colors.card : colors.card }}>
      <OwnerDashboard />
    </SafeAreaView>
  );
}
