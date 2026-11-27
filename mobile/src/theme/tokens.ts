export const palette = {
  primary: '#1264E8',
  accent: '#38BDF8',
  success: '#059669',
  lightBackground: '#F1F7FD',
  lightCard: '#FFFFFF',
  darkBackground: '#101E34',
  darkCard: '#172C46',
} as const;

/** Ink, line, and amber values are the V2.1 stylesheet variables. */
export const lightColors = {
  background: palette.lightBackground,
  card: palette.lightCard,
  text: '#10263E',
  muted: '#50677E',
  line: '#DCE6F1',
  soft: '#E5EFFC',
  primary: palette.primary,
  primaryText: '#1158C4',
  accent: palette.accent,
  success: palette.success,
  warning: '#9A5A00',
  error: '#DC2626',
  onPrimary: '#FFFFFF',
} as const;

export const darkColors = {
  background: palette.darkBackground,
  card: palette.darkCard,
  text: '#F0F6FF',
  muted: '#A9BED7',
  line: '#304761',
  soft: '#233F60',
  primary: palette.primary,
  primaryText: '#83C7FF',
  accent: palette.accent,
  success: '#67E8B4',
  warning: '#F9C46B',
  error: '#FF9B9B',
  onPrimary: '#FFFFFF',
} as const;

export type ThemeColors = {
  background: string;
  card: string;
  text: string;
  muted: string;
  line: string;
  soft: string;
  primary: string;
  primaryText: string;
  accent: string;
  success: string;
  warning: string;
  error: string;
  onPrimary: string;
};

export type ColorSchemeName = 'light' | 'dark';
export type ThemePreference = 'light' | 'dark' | 'system';

export const radius = {
  card: 19,
  input: 12,
  button: 14,
} as const;

export const space = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 20,
  xxl: 24,
} as const;

export const touchTarget = 48;

export function resolveScheme(
  preference: ThemePreference,
  systemScheme: ColorSchemeName | null | undefined,
): ColorSchemeName {
  if (preference === 'light' || preference === 'dark') {
    return preference;
  }
  return systemScheme === 'dark' ? 'dark' : 'light';
}

export function colorsFor(scheme: ColorSchemeName): ThemeColors {
  return scheme === 'dark' ? darkColors : lightColors;
}
