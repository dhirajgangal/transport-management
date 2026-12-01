import { View } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';

export type Tone = 'neutral' | 'success' | 'warning' | 'error';

export function StatusBadge({ label, tone = 'neutral' }: { label: string; tone?: Tone }) {
  const { colors } = useTheme();
  const color = tone === 'success' ? colors.success : tone === 'warning' ? colors.warning : tone === 'error' ? colors.error : colors.primaryText;
  return (
    <View style={{ alignSelf: 'flex-start', backgroundColor: colors.soft, borderRadius: radius.pill, paddingHorizontal: 10, paddingVertical: 4 }}>
      <AppText variant="caption" weight="semibold" numberOfLines={1} style={{ color }}>
        {label}
      </AppText>
    </View>
  );
}
