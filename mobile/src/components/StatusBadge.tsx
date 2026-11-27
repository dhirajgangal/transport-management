import { View } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';

type Tone = 'neutral' | 'success' | 'warning' | 'error';

export function StatusBadge({ label, tone = 'neutral' }: { label: string; tone?: Tone }) {
  const { colors } = useTheme();
  const color = tone === 'success' ? colors.success : tone === 'warning' ? colors.warning : tone === 'error' ? colors.error : colors.primary;
  return (
    <View style={{ alignSelf: 'flex-start', backgroundColor: colors.soft, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 }}>
      <AppText weight="semibold" style={{ color }}>
        {label}
      </AppText>
    </View>
  );
}
