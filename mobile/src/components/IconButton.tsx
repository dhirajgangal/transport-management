import { Pressable, type PressableProps } from 'react-native';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { touchTarget } from '@/theme/tokens';

export function IconButton({
  label,
  glyph,
  ...props
}: PressableProps & { label: string; glyph: string }) {
  const { colors } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      hitSlop={8}
      style={{
        width: touchTarget,
        height: touchTarget,
        borderRadius: 14,
        alignItems: 'center',
        justifyContent: 'center',
        backgroundColor: colors.soft,
      }}
      {...props}
    >
      <AppText weight="bold" style={{ color: colors.primary, fontSize: 22 }}>
        {glyph}
      </AppText>
    </Pressable>
  );
}
