import { Text, type TextProps, type TextStyle } from 'react-native';

import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';

type Weight = 'regular' | 'semibold' | 'bold';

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

export function AppText({
  weight = 'regular',
  muted = false,
  style,
  ...props
}: TextProps & { weight?: Weight; muted?: boolean }) {
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const fontFamily = families[locale]?.[weight] ?? families.en[weight];
  const textStyle: TextStyle = {
    color: muted ? colors.muted : colors.text,
    fontFamily,
    flexShrink: 1,
  };
  return <Text {...props} style={[textStyle, style]} />;
}
