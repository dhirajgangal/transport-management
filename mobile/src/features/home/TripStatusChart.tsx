import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';
import { useTheme } from '@/theme/ThemeProvider';
import { space, touchTarget } from '@/theme/tokens';

/** How the company's trips stand now, by status. Empty statuses are left out. */
export function TripStatusChart({ counts }: { counts: Record<string, number> | undefined }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const rows = Object.entries(counts ?? {}).filter(([, count]) => count > 0);
  if (rows.length === 0) {
    return null;
  }
  const largest = Math.max(...rows.map(([, count]) => count));
  return (
    <AppCard style={{ gap: space.xs }}>
      <AppText variant="label">{t('dash.byStatus')}</AppText>
      {rows.map(([status, count]) => {
        const key = tripStatusLabelKey(status);
        const label = key ? t(key) : status;
        const tone = tripStatusTone(status);
        return (
          <AnimatedPressable
            key={status}
            accessibilityRole="button"
            accessibilityLabel={`${label}: ${count}`}
            onPress={() => router.push(`/(app)/trips?status=${status}` as Parameters<typeof router.push>[0])}
            style={{ minHeight: touchTarget, justifyContent: 'center', gap: space.xs }}
          >
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.sm }}>
              <AppText variant="caption">{label}</AppText>
              <AppText variant="label" tabular>{String(count)}</AppText>
            </View>
            <View style={{ height: 8, borderRadius: 4, width: `${Math.max(3, (count / largest) * 100)}%`, backgroundColor: tone === 'success' ? colors.success : tone === 'warning' ? colors.warning : tone === 'error' ? colors.error : colors.primary }} />
          </AnimatedPressable>
        );
      })}
    </AppCard>
  );
}
