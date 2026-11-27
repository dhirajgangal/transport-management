import { TextInput, View, type TextInputProps } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function AppInput({
  label,
  error,
  ...props
}: TextInputProps & { label: string; error?: string }) {
  const { colors, scheme } = useTheme();
  return (
    <View style={{ gap: 8 }}>
      <AppText weight="semibold">{label}</AppText>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.muted}
        style={{
          minHeight: touchTarget,
          borderRadius: radius.input,
          borderWidth: 1,
          borderColor: error ? colors.error : colors.line,
          backgroundColor: scheme === 'dark' ? colors.background : colors.card,
          color: colors.text,
          paddingHorizontal: 14,
          fontSize: 16,
        }}
        {...props}
      />
      {error ? <AppText style={{ color: colors.error }}>{error}</AppText> : null}
    </View>
  );
}
