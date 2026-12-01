import { StyleSheet, Text, type TextProps, type TextStyle } from 'react-native';

import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { indicLineScale, typography, type TypeRole } from '@/theme/tokens';

export type Weight = 'regular' | 'semibold' | 'bold';

const families: Record<string, Record<Weight, string>> = {
  en: {
    regular: 'Inter_400Regular',
    semibold: 'Inter_600SemiBold',
    bold: 'Inter_700Bold',
  },
  hi: {
    regular: 'NotoSansDevanagari_400Regular',
    semibold: 'NotoSansDevanagari_600SemiBold',
    bold: 'NotoSansDevanagari_700Bold',
  },
  gu: {
    regular: 'NotoSansGujarati_400Regular',
    semibold: 'NotoSansGujarati_600SemiBold',
    bold: 'NotoSansGujarati_700Bold',
  },
};

export function fontFor(locale: string, weight: Weight): string {
  return families[locale]?.[weight] ?? families.en[weight];
}

export function lineHeightFor(locale: string, lineHeight: number): number {
  return locale === 'en' ? lineHeight : Math.round(lineHeight * indicLineScale);
}

export function AppText({
  variant = 'body',
  weight,
  muted = false,
  tabular = false,
  style,
  ...props
}: TextProps & { variant?: TypeRole; weight?: Weight; muted?: boolean; tabular?: boolean }) {
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const role = typography[variant];
  const override = StyleSheet.flatten(style) as TextStyle | undefined;
  const fontSize = override?.fontSize ?? role.fontSize;
  // A caller that changes only the size still gets a line tall enough for it.
  const lineHeight = override?.lineHeight
    ?? lineHeightFor(locale, override?.fontSize ? Math.round(override.fontSize * 1.4) : role.lineHeight);
  const textStyle: TextStyle = {
    color: muted ? colors.muted : colors.text,
    fontFamily: fontFor(locale, weight ?? role.weight),
    fontSize,
    flexShrink: 1,
    ...(tabular ? { fontVariant: ['tabular-nums'] } : null),
  };
  // Android can measure a Hindi or Gujarati label that sizes to its own content slightly short and
  // wrap its last word out of sight. Give such a label a stretched width or `numberOfLines={1}`.
  // `textBreakStrategy="simple"` makes it worse: it cuts conjuncts off single words.
  return <Text {...props} style={[textStyle, style, { lineHeight }]} />;
}
