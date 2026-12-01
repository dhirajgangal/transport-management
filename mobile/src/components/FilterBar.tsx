import { ScrollView, View } from 'react-native';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space, touchTarget } from '@/theme/tokens';

/** One row of choices that scrolls sideways, so long translations never wrap into a second row. */
export function FilterBar({
  options,
  value,
  onChange,
}: {
  options: { id: string; label: string }[];
  value: string;
  onChange: (id: string) => void;
}) {
  const { colors } = useTheme();
  return (
    <View style={{ borderRadius: radius.button, backgroundColor: colors.soft }}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ padding: space.xs, gap: space.xs, flexGrow: 1 }}>
        {options.map((option) => {
          const selected = option.id === value;
          return (
            <AnimatedPressable
              key={option.id}
              accessibilityState={{ selected }}
              feedback={selected ? undefined : 'selection'}
              onPress={() => onChange(option.id)}
              style={{ flexGrow: 1, minHeight: touchTarget - space.sm, paddingHorizontal: space.lg, alignItems: 'center', justifyContent: 'center', borderRadius: radius.input, backgroundColor: selected ? colors.primary : 'transparent' }}
            >
              <AppText variant="label" numberOfLines={1} style={{ color: selected ? colors.onPrimary : colors.muted }}>{option.label}</AppText>
            </AnimatedPressable>
          );
        })}
      </ScrollView>
    </View>
  );
}
