export const palette = {
  primary: '#1264E8',
  accent: '#38BDF8',
  success: '#059669',
  lightBackground: '#F1F7FD',
  lightCard: '#FFFFFF',
  darkBackground: '#101E34',
  darkCard: '#172C46',
} as const;

/** The V2.1 hero gradient. White text on it stays at 4.5:1 or better from end to end. */
export const heroGradient = ['#0C439C', '#1264E8', '#087EAF'] as const;

/** Ink, line, and amber values are the V2.1 stylesheet variables. */
export const lightColors = {
  background: palette.lightBackground,
  card: palette.lightCard,
  text: '#10263E',
  muted: '#50677E',
  line: '#DCE6F1',
  soft: '#E5EFFC',
  /** Fills behind white text. Use `primaryText` for coloured text and icons. */
  primary: palette.primary,
  primaryText: '#1158C4',
  accent: palette.accent,
  /** The kit's darker green: the brand green is 3.2:1 on the soft fill. */
  success: '#047857',
  warning: '#9A5A00',
  /** Darker than the kit's #DC2626, which is 4.2:1 on the soft fill. */
  error: '#C81E1E',
  onPrimary: '#FFFFFF',
  danger: '#B91C1C',
  onHero: '#FFFFFF',
  onHeroMuted: '#E3F2FF',
  scrim: 'rgba(16,30,52,0.45)',
  ripple: 'rgba(16,38,62,0.10)',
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
  danger: '#B91C1C',
  onHero: '#FFFFFF',
  onHeroMuted: '#E3F2FF',
  scrim: 'rgba(4,10,20,0.60)',
  ripple: 'rgba(255,255,255,0.14)',
} as const;

export type ThemeColors = { [K in keyof typeof lightColors]: string };

export type ColorSchemeName = 'light' | 'dark';
export type ThemePreference = 'light' | 'dark' | 'system';

/**
 * Frosted surfaces. `canvas` sits over the page background, `hero` over the gradient or artwork and is
 * more opaque so muted text keeps 4.5:1. `fallback` is used wherever blur is unavailable or unwanted.
 */
export const glass = {
  light: {
    canvas: 'rgba(255,255,255,0.72)',
    hero: 'rgba(255,255,255,0.86)',
    fallback: 'rgba(255,255,255,0.96)',
    border: 'rgba(255,255,255,0.65)',
    highlight: 'rgba(255,255,255,0.80)',
  },
  dark: {
    canvas: 'rgba(23,44,70,0.72)',
    hero: 'rgba(23,44,70,0.86)',
    fallback: 'rgba(23,44,70,0.98)',
    border: 'rgba(131,199,255,0.18)',
    highlight: 'rgba(255,255,255,0.08)',
  },
} as const;

export const blur = { bar: 40, sheet: 60 } as const;

export const radius = {
  input: 12,
  tile: 14,
  button: 14,
  card: 19,
  hero: 20,
  sheet: 24,
  pill: 999,
} as const;

export const space = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 20,
  xxl: 24,
} as const;

export const layout = {
  screenPadding: space.lg,
  cardPadding: 14,
  stackGap: space.md,
  /** Between a field's label, its control and its message. */
  labelGap: 6,
  headerHeight: 56,
  buttonHeight: 50,
  fieldHeight: 48,
  iconTile: 40,
} as const;

export const iconSize = { sm: 18, md: 20, lg: 22, module: 36 } as const;

/** Shadows use `boxShadow`. Dark surfaces rely on their line, not on a shadow. */
export const elevation = {
  card: '0px 5px 16px rgba(15,49,83,0.05)',
  hero: '0px 7px 20px rgba(18,100,232,0.18)',
  sheet: '0px -6px 24px rgba(4,10,20,0.18)',
} as const;

/** Sizes are 1–2 dp above the kit's smallest text so Hindi, Gujarati and drivers can read it. */
export const typography = {
  display: { fontSize: 30, lineHeight: 38, weight: 'bold' },
  title: { fontSize: 20, lineHeight: 28, weight: 'bold' },
  heading: { fontSize: 16, lineHeight: 24, weight: 'semibold' },
  value: { fontSize: 20, lineHeight: 28, weight: 'bold' },
  body: { fontSize: 15, lineHeight: 22, weight: 'regular' },
  label: { fontSize: 13, lineHeight: 19, weight: 'semibold' },
  caption: { fontSize: 12, lineHeight: 18, weight: 'regular' },
  /** Typed text. 16 keeps iOS from zooming into a focused field. */
  input: { fontSize: 16, lineHeight: 22, weight: 'regular' },
  button: { fontSize: 15, lineHeight: 22, weight: 'semibold' },
  tab: { fontSize: 11, lineHeight: 16, weight: 'semibold' },
} as const;

export type TypeRole = keyof typeof typography;

/** Devanagari and Gujarati matras need more room than Latin text. */
export const indicLineScale = 1.1;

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
