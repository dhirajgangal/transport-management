import { useTheme } from '@/theme/ThemeProvider';

/** Pull-to-refresh colours: a spinner and, on Android, its disc that read on both themes. */
export function useRefreshColors() {
  const { colors } = useTheme();
  return { tintColor: colors.primaryText, colors: [colors.primaryText], progressBackgroundColor: colors.card };
}
