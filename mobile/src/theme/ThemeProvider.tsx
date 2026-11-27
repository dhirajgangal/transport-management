import { createContext, useContext, type ReactNode } from 'react';
import { useColorScheme } from 'react-native';

import { colorsFor, resolveScheme, type ColorSchemeName, type ThemeColors, type ThemePreference } from '@/theme/tokens';

type ThemeValue = {
  scheme: ColorSchemeName;
  colors: ThemeColors;
  preference: ThemePreference;
};

const ThemeContext = createContext<ThemeValue>({
  scheme: 'light',
  colors: colorsFor('light'),
  preference: 'system',
});

export function ThemeProvider({
  preference,
  children,
}: {
  preference: ThemePreference;
  children: ReactNode;
}) {
  const system = useColorScheme();
  const scheme = resolveScheme(preference, system === 'dark' ? 'dark' : 'light');
  const value: ThemeValue = { scheme, colors: colorsFor(scheme), preference };
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeValue {
  return useContext(ThemeContext);
}
