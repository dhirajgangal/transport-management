import { useState, type ReactNode } from 'react';
import { TextInput, View, type TextInputProps } from 'react-native';

import { AppText, fontFor } from '@/components/AppText';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space } from '@/theme/tokens';

export function AppInput({
  label,
  error,
  helper,
  suffix,
  fill = 'card',
  onFocus,
  onBlur,
  ...props
}: TextInputProps & { label: string; error?: string; helper?: string; suffix?: ReactNode; fill?: 'card' | 'soft' }) {
  const { colors, scheme } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const [focused, setFocused] = useState(false);
  return (
    <View style={{ gap: 6 }}>
      <AppText variant="label">{label}</AppText>
      <View
        style={{
          minHeight: layout.fieldHeight,
          flexDirection: 'row',
          alignItems: 'center',
          borderRadius: radius.input,
          borderWidth: 1,
          borderColor: error ? colors.error : focused ? colors.primaryText : colors.line,
          backgroundColor: fill === 'soft' ? colors.soft : colors.background,
        }}
      >
        <TextInput
          accessibilityLabel={label}
          placeholderTextColor={colors.muted}
          cursorColor={colors.primaryText}
          selectionHandleColor={colors.primaryText}
          keyboardAppearance={scheme}
          onFocus={(event) => {
            setFocused(true);
            onFocus?.(event);
          }}
          onBlur={(event) => {
            setFocused(false);
            onBlur?.(event);
          }}
          style={{
            flex: 1,
            minHeight: layout.fieldHeight,
            color: colors.text,
            paddingHorizontal: space.md,
            fontSize: 16,
            fontFamily: fontFor(locale, 'regular'),
          }}
          {...props}
        />
        {suffix}
      </View>
      {error ? (
        <AppText variant="caption" accessibilityLiveRegion="polite" style={{ color: colors.error }}>
          {error}
        </AppText>
      ) : helper ? (
        <AppText variant="caption" muted>
          {helper}
        </AppText>
      ) : null}
    </View>
  );
}
