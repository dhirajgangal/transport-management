import { Pressable, View } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function ChoiceChips({
  options,
  value,
  onChange,
  group,
}: {
  options: { id: string; label: string }[];
  value: string;
  onChange: (id: string) => void;
  /** Names the group for screen readers when two groups offer the same choices. */
  group?: string;
}) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
      {options.map((option) => {
        const selected = option.id === value;
        return (
          <Pressable
            key={option.id}
            accessibilityRole="button"
            accessibilityState={{ selected }}
            accessibilityLabel={group ? `${group}: ${option.label}` : undefined}
            onPress={() => onChange(option.id)}
            style={{
              minHeight: touchTarget,
              justifyContent: 'center',
              paddingHorizontal: 14,
              borderRadius: radius.button,
              backgroundColor: selected ? colors.primary : colors.card,
              borderWidth: 1,
              borderColor: selected ? colors.primary : colors.line,
            }}
          >
            <AppText weight="semibold" style={{ color: selected ? colors.onPrimary : colors.text }}>
              {option.label}
            </AppText>
          </Pressable>
        );
      })}
    </View>
  );
}
