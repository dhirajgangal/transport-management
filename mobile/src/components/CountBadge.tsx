import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { Pop } from '@/components/Motion';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

/** An unread count over the top corner of an icon. Nothing is drawn for zero. */
export function CountBadge({ count }: { count: number }) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  if (count < 1) {
    return null;
  }
  return (
    // Keyed by the count, so a new number pops once and an unchanged one stays still.
    <View pointerEvents="none" style={{ position: 'absolute', top: -5, right: -8 }}>
      <Pop key={count}>
        <View
          accessible
          accessibilityLabel={t('saas.unreadCount', { count })}
          style={{ minWidth: 18, height: 18, paddingHorizontal: space.xs, borderRadius: radius.pill, backgroundColor: colors.danger, alignItems: 'center', justifyContent: 'center' }}
        >
          <AppText variant="tab" maxFontSizeMultiplier={1} style={{ color: colors.onPrimary, lineHeight: 14 }}>
            {count > 99 ? '99+' : String(count)}
          </AppText>
        </View>
      </Pop>
    </View>
  );
}
