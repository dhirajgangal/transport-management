import { View } from 'react-native';

import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, radius, space } from '@/theme/tokens';

/** The kit's soft note: a rule or caveat the reader should know before acting. */
export function InfoNote({ text }: { text: string }) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', gap: space.sm, padding: space.md, borderRadius: radius.input, backgroundColor: colors.soft }}>
      <KitIcon name="document" size={iconSize.sm} color={colors.primaryText} />
      <AppText variant="caption" style={{ flex: 1, color: colors.primaryText }}>{text}</AppText>
    </View>
  );
}
