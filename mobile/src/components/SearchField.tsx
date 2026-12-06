import { TextInput, View } from 'react-native';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { fontFor } from '@/components/AppText';
import { Glyph } from '@/components/Glyph';
import { KitIcon } from '@/components/KitIcon';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, layout, radius, space, touchTarget, typography } from '@/theme/tokens';

export function SearchField({
  label,
  value,
  onChange,
  clear,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  /** Shown only while there is something to reset. */
  clear?: { label: string; onPress: () => void };
}) {
  const { colors, scheme } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  return (
    <View style={{ minHeight: layout.fieldHeight, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingLeft: space.md, borderRadius: radius.input, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.card }}>
      <KitIcon name="search" size={iconSize.sm} color={colors.muted} />
      <TextInput
        accessibilityLabel={label}
        value={value}
        onChangeText={onChange}
        placeholder={label}
        placeholderTextColor={colors.muted}
        cursorColor={colors.primaryText}
        selectionHandleColor={colors.primaryText}
        keyboardAppearance={scheme}
        autoCorrect={false}
        returnKeyType="search"
        style={{ flex: 1, minHeight: layout.fieldHeight, color: colors.text, fontSize: typography.input.fontSize, fontFamily: fontFor(locale, 'regular') }}
      />
      {clear ? (
        <AnimatedPressable accessibilityRole="button" accessibilityLabel={clear.label} onPress={clear.onPress} style={{ width: touchTarget, height: touchTarget, alignItems: 'center', justifyContent: 'center' }}>
          <Glyph name="close" size={iconSize.sm} color={colors.primaryText} />
        </AnimatedPressable>
      ) : null}
    </View>
  );
}
