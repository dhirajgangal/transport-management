import { createContext, useContext, useEffect, type ReactNode } from 'react';
import { Appearance, useColorScheme } from 'react-native';

import { paintNavigationBar } from '@/theme/systemBars';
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
  // System surfaces (date dialog, keyboard, text menus) follow the app's choice, not only the phone's.
  useEffect(() => {
    Appearance.setColorScheme?.(preference === 'system' ? 'unspecified' : preference);
  }, [preference]);
  const scheme = resolveScheme(preference, system === 'dark' ? 'dark' : 'light');
  useEffect(() => paintNavigationBar(scheme), [scheme]);
  const value: ThemeValue = { scheme, colors: colorsFor(scheme), preference };
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeValue {
  return useContext(ThemeContext);
}
