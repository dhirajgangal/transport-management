import { useState, type ReactNode } from 'react';
import { TextInput, View, type TextInputProps } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fontFor } from '@/components/AppText';
import { FieldLabel, FieldMessage, fieldFrame, useFieldError } from '@/components/FieldParts';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space, typography } from '@/theme/tokens';

export function AppInput({
  label,
  error,
  helper,
  suffix,
  fill = 'card',
  onFocus,
  onBlur,
  required,
  ...props
}: TextInputProps & { label: string; error?: string; helper?: string; suffix?: ReactNode; fill?: 'card' | 'soft'; required?: boolean }) {
  const { colors, scheme } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const [focused, setFocused] = useState(false);
  const locked = props.editable === false || props.readOnly === true;
  const { t } = useTranslation();
  const shownError = useFieldError(error, required, props.value);
  return (
    <View style={{ gap: layout.labelGap }}>
      <FieldLabel label={label} required={required} />
      <View
        style={{
          minHeight: layout.fieldHeight,
          flexDirection: 'row',
          alignItems: 'center',
          borderRadius: radius.input,
          ...fieldFrame(colors, { error: shownError, focused, disabled: locked, fill }),
        }}
      >
        <TextInput
          accessibilityLabel={label}
          accessibilityHint={required ? t('validation.required') : undefined}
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
            color: locked ? colors.muted : colors.text,
            // A long message starts at the top of a taller box.
            ...(props.multiline ? { minHeight: layout.fieldHeight * 2, paddingVertical: space.md, textAlignVertical: 'top' as const } : null),
            paddingHorizontal: space.md,
            fontSize: typography.input.fontSize,
            fontFamily: fontFor(locale, 'regular'),
          }}
          {...props}
        />
        {suffix}
      </View>
      <FieldMessage error={shownError} helper={helper} />
    </View>
  );
}
