import { useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import type { NamedOption } from '@/features/masters/masterApi';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space, touchTarget } from '@/theme/tokens';

/** The costs entered most on the road, in the order of the reference screens. */
const COMMON = ['loading_labour', 'unloading_labour', 'entry_fee', 'gate_pass_fee', 'pan_mava', 'greasing', 'ticket_fare', 'roadside_garage', 'other_driver'];

/** One tap for a common category. Every category stays available in the selector below. */
export function CategoryShortcuts({ categories, value, onChange }: { categories: NamedOption[]; value: string; onChange: (id: string) => void }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  // With very large text two columns would break words apart, so each category takes a full row.
  const { fontScale } = useWindowDimensions();
  const width = fontScale > 1.5 ? '100%' : '50%';
  const common = COMMON.flatMap((code) => categories.find((item) => item.code === code) ?? []);
  if (common.length === 0) {
    return null;
  }
  return (
    <View style={{ gap: space.sm }}>
      <AppText variant="label">{t('driver.commonCategories')}</AppText>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -space.xs, rowGap: space.sm }}>
        {common.map((item) => {
          const selected = value === String(item.id);
          return (
            <View key={item.id} style={{ width, paddingHorizontal: space.xs }}>
              <AnimatedPressable
                scale="card"
                feedback="selection"
                accessibilityState={{ selected }}
                accessibilityLabel={item.label}
                onPress={() => onChange(String(item.id))}
                style={{ flexGrow: 1, minHeight: touchTarget, justifyContent: 'center', paddingHorizontal: space.md, paddingVertical: space.sm, borderRadius: radius.input, borderWidth: 1, borderColor: selected ? colors.primary : colors.line, backgroundColor: selected ? colors.primary : colors.card }}
              >
                <AppText variant="label" style={{ alignSelf: 'stretch', textAlign: 'center', color: selected ? colors.onPrimary : colors.text }}>{item.label}</AppText>
              </AnimatedPressable>
            </View>
          );
        })}
      </View>
    </View>
  );
}
