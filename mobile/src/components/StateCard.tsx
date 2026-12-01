import { View } from 'react-native';

import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

/** The kit's full-card message for an error, a refusal or a blocked account. */
export function StateCard({
  icon,
  title,
  body,
  tone = 'primary',
}: {
  icon: KitIconName;
  title: string;
  body: string;
  tone?: 'primary' | 'error';
}) {
  const { colors } = useTheme();
  const accent = tone === 'error' ? colors.error : colors.primaryText;
  return (
    <AppCard style={{ alignItems: 'center', gap: space.sm, paddingVertical: space.xxl }}>
      <View style={{ width: 64, height: 64, borderRadius: radius.card, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
        <KitIcon name={icon} size={28} color={accent} />
      </View>
      <AppText variant="title" accessibilityRole="header" style={{ alignSelf: 'stretch', textAlign: 'center' }}>{title}</AppText>
      <AppText muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{body}</AppText>
    </AppCard>
  );
}
